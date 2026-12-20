<?php

declare(strict_types=1);

namespace App\Tests\Identite\Application\Command\ProlongerJoueur;

use App\Identite\Application\Command\ProlongerJoueur\ProlongerJoueurCommand;
use App\Identite\Application\Command\ProlongerJoueur\ProlongerJoueurHandler;
use App\Tests\Helper\Builder\JoueurBuilder;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryRepository\JoueurInMemoryRepository;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class ProlongerJoueurHandlerTest extends TestCase
{
    public function testProlongeUnJoueurQuiEnADeBesoin(): void
    {
        // Given un joueur cree a 12 h (il expire a 20 h) et une requete a 17 h
        $joueurs = new JoueurInMemoryRepository();
        $joueurs->enregistrer(JoueurBuilder::unJoueur()->creeLe('2026-12-20T12:00:00+00:00')->build());
        $horloge = new FrozenClock('2026-12-20T12:00:00+00:00');
        $horloge->avancerDe('5 hours');

        // When on le prolonge
        (new ProlongerJoueurHandler($joueurs, $horloge))(new ProlongerJoueurCommand(ControlledUuidGenerator::identifiant(1)));

        // Then il expire maintenant a 01 h le lendemain (17 h + 8 h)
        self::assertSame('2026-12-21T01:00:00+00:00', $joueurs->lire(ControlledUuidGenerator::identifiant(1))?->expireLe()->format(\DATE_ATOM));
    }

    public function testNEcritRienQuandIlResteAssezDeVie(): void
    {
        // Given un joueur frais et une requete 5 minutes plus tard
        $joueurs = new JoueurInMemoryRepository();
        $joueurs->enregistrer(JoueurBuilder::unJoueur()->creeLe('2026-12-20T12:00:00+00:00')->build());
        $horloge = new FrozenClock('2026-12-20T12:00:00+00:00');
        $horloge->avancerDe('5 minutes');

        // When on demande la prolongation
        (new ProlongerJoueurHandler($joueurs, $horloge))(new ProlongerJoueurCommand(ControlledUuidGenerator::identifiant(1)));

        // Then aucune ecriture de plus (une seule : celle de la preparation du test)
        self::assertSame(1, $joueurs->nombreDEnregistrements());
    }

    public function testUnJoueurExpireOuInconnuNEstPasRessuscite(): void
    {
        // Given un joueur expire depuis une heure
        $joueurs = new JoueurInMemoryRepository();
        $joueurs->enregistrer(JoueurBuilder::unJoueur()->creeLe('2026-12-20T12:00:00+00:00')->build());
        $horloge = new FrozenClock('2026-12-20T12:00:00+00:00');
        $horloge->avancerDe('9 hours');
        $handler = new ProlongerJoueurHandler($joueurs, $horloge);

        // When on demande sa prolongation, et celle d'un inconnu
        $handler(new ProlongerJoueurCommand(ControlledUuidGenerator::identifiant(1)));
        $handler(new ProlongerJoueurCommand(ControlledUuidGenerator::identifiant(99)));

        // Then rien n'a ete ecrit
        self::assertSame(1, $joueurs->nombreDEnregistrements());
        self::assertSame('2026-12-20T20:00:00+00:00', $joueurs->lire(ControlledUuidGenerator::identifiant(1))?->expireLe()->format(\DATE_ATOM));
    }
}
