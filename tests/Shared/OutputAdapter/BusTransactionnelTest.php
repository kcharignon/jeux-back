<?php

declare(strict_types=1);

namespace App\Tests\Shared\OutputAdapter;

use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Application\Bus\QueryBusInterface;
use App\Tests\Helper\Base\DatabaseTestCase;
use App\Tests\Shared\Fixture\CommandeEssai;
use App\Tests\Shared\Fixture\ExempleException;
use App\Tests\Shared\Fixture\RequeteEssai;

/**
 * Les vrais bus, cables par la configuration (config/packages/messenger.yaml) : une commande est atomique,
 * une requete passe par son propre bus.
 */
final class BusTransactionnelTest extends DatabaseTestCase
{
    public function testUneCommandeReussieValideSesEcritures(): void
    {
        // Given le vrai bus de commandes
        $bus = self::getContainer()->get(CommandBusInterface::class);
        self::assertInstanceOf(CommandBusInterface::class, $bus);

        // When la commande reussit
        $resultat = $bus->dispatch(new CommandeEssai('ecrire'));

        // Then son resultat est rendu et ce qu'elle a cree existe
        self::assertSame('ecrit', $resultat);
        self::assertNotNull($this->connexion()->fetchOne("SELECT to_regclass('pg_temp.essai_bus')"));
    }

    public function testUneCommandeQuiEchoueNEcritRien(): void
    {
        // Given le vrai bus de commandes
        $bus = self::getContainer()->get(CommandBusInterface::class);
        self::assertInstanceOf(CommandBusInterface::class, $bus);

        // When la commande cree une table puis leve une exception metier
        try {
            $bus->dispatch(new CommandeEssai('echouer'));
            self::fail('L\'exception metier aurait du remonter.');
        } catch (ExempleException $exception) {
            // Then l'exception metier remonte deballee...
            self::assertSame('SALLE_PLEINE', $exception->codeErreur());
        }

        // ... et la table n'existe pas : la transaction du bus a tout annule
        self::assertNull($this->connexion()->fetchOne("SELECT to_regclass('pg_temp.essai_bus')"));
    }

    public function testLeBusDeRequetesTrouveSonHandlerSurSonPropreBus(): void
    {
        // Given le vrai bus de lecture
        $bus = self::getContainer()->get(QueryBusInterface::class);
        self::assertInstanceOf(QueryBusInterface::class, $bus);

        // When on pose une requete
        $reponse = $bus->ask(new RequeteEssai('lire'));

        // Then son handler (enregistre sur query.bus) repond
        self::assertSame('lu', $reponse);
    }
}
