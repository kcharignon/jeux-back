<?php

declare(strict_types=1);

namespace App\Tests\Jeu\OutputAdapter;

use App\Jeu\Domain\Model\Action;
use App\Jeu\Domain\Model\Partie;
use App\Jeu\Domain\Model\PartieId;
use App\Jeu\Infrastructure\Purge\PartiesAnciennesPurgeur;
use App\Jeu\Infrastructure\Repository\PartiePostgreSQLRepository;
use App\Tests\Helper\Base\DatabaseTestCase;
use App\Tests\Helper\Jeu\MiniJeuDeComptage;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;

final class PartiesAnciennesPurgeurTest extends DatabaseTestCase
{
    public function testSupprimeLesPartiesDeBientotDouzeHeuresAvecLeurJournalEtGardeLesRecentes(): void
    {
        // Given une partie creee a minuit (avec un coup joue) et une creee a midi
        $regles = new MiniJeuDeComptage();
        $repository = new PartiePostgreSQLRepository($this->connexion());
        $ancienne = Partie::creer(PartieId::depuis(ControlledUuidGenerator::identifiant(1)), $regles, ['JOUEUR01', 'JOUEUR02'], 1, new \DateTimeImmutable('2026-12-20T00:00:00+00:00'));
        $ancienne->appliquer($regles, new Action('a1', 'ajouter', 'JOUEUR01', ['valeur' => 2]), new \DateTimeImmutable('2026-12-20T00:00:05+00:00'));
        $repository->enregistrer($ancienne);
        $repository->enregistrer(Partie::creer(PartieId::depuis(ControlledUuidGenerator::identifiant(2)), $regles, ['JOUEUR01', 'JOUEUR02'], 2, new \DateTimeImmutable('2026-12-20T12:00:00+00:00')));

        // When on purge a midi pile (la premiere a 12 h pile, la limite incluse)
        $purgeur = new PartiesAnciennesPurgeur($this->connexion());
        $supprimees = $purgeur->purger(new \DateTimeImmutable('2026-12-20T12:00:00+00:00'));

        // Then la vieille est partie avec son journal, la recente reste
        self::assertSame('parties', $purgeur->nom());
        self::assertSame(1, $supprimees);
        self::assertSame(1, $this->compter('partie'));
        self::assertSame(0, $this->compter('action_partie'));
        self::assertSame(3, $this->compter('evenement_partie'));
    }
}
