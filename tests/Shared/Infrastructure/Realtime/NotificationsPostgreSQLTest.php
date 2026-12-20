<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Realtime;

use App\Shared\Infrastructure\Realtime\NotificationsPostgreSQL;
use App\Tests\Helper\Base\ConnexionAutonome;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * La vraie base : `LISTEN` sur une connexion dediee, des notifications recues dans l'ordre, et la connexion refaite apres
 * une coupure (le compteur `reconnexions()` change : l'appelant relit tout). Les envois partent d'une SECONDE connexion :
 * un NOTIFY dans la transaction d'un test (DAMA) ne partirait jamais.
 */
final class NotificationsPostgreSQLTest extends KernelTestCase
{
    private function connexion(): Connection
    {
        self::bootKernel();
        $connexion = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connexion);

        return $connexion;
    }

    public function testLesNotificationsArriventDansLOrdreEtUneSeuleFois(): void
    {
        // Given une ecoute sur un canal de test
        $modele = $this->connexion();
        $ecoute = new NotificationsPostgreSQL($modele);
        $ecoute->ecouter('canal_essai');
        $envoi = ConnexionAutonome::ouvrir($modele);

        // When deux notifications partent
        $envoi->exec("SELECT pg_notify('canal_essai', 'K7M2QX')");
        $envoi->exec("SELECT pg_notify('canal_essai', 'ABCDEF')");

        // Then on les recoit dans l'ordre, puis plus rien
        self::assertSame(['K7M2QX', 'ABCDEF'], $ecoute->recuperer());
        self::assertSame([], $ecoute->recuperer());
        self::assertSame(0, $ecoute->reconnexions());
    }

    public function testLaConnexionCoupeeEstRefaiteEtLEcouteContinue(): void
    {
        // Given une ecoute en cours
        $modele = $this->connexion();
        $envoi = ConnexionAutonome::ouvrir($modele);
        $debut = $modele->fetchOne('SELECT clock_timestamp()');
        $ecoute = new NotificationsPostgreSQL($modele);
        $ecoute->ecouter('canal_essai');
        self::assertSame([], $ecoute->recuperer());

        // When la base coupe cette connexion (redemarrage, reseau...) : seule la notre, nee apres `$debut`
        $coupure = $envoi->prepare("SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE pid <> pg_backend_pid() AND backend_start >= :debut AND (query LIKE 'LISTEN canal_essai%' OR query = 'SELECT 1')");
        $coupure->execute(['debut' => $debut]);
        $ecoute->recuperer();

        // Then la connexion est refaite (le compteur change) et une nouvelle notification arrive
        self::assertSame(1, $ecoute->reconnexions());
        $envoi->exec("SELECT pg_notify('canal_essai', 'ZZZZZZ')");
        self::assertSame(['ZZZZZZ'], $ecoute->recuperer());
    }

    public function testUnNomDeCanalDouteuxEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new NotificationsPostgreSQL($this->connexion()))->ecouter('salle; DROP TABLE salle');
    }
}
