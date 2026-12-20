<?php

declare(strict_types=1);

namespace App\Tests\Identite\OutputAdapter;

use App\Identite\Domain\Model\JoueurId;
use App\Identite\Domain\Model\Pseudo;
use App\Identite\Infrastructure\Repository\JoueurPostgreSQLRepository;
use App\Tests\Helper\Base\DatabaseTestCase;
use App\Tests\Helper\Builder\JoueurBuilder;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;

/** Persistance reelle : chaque test tourne dans une transaction annulee et cree ses propres donnees. */
final class JoueurPostgreSQLRepositoryTest extends DatabaseTestCase
{
    public function testUnJoueurEnregistrePuisRetrouveEstIdentique(): void
    {
        // Given un joueur enregistre
        $repository = new JoueurPostgreSQLRepository($this->connexion());
        $joueur = JoueurBuilder::unJoueur()->avecPseudo('Léa')->creeLe('2026-12-20T12:00:00.123456+00:00')->build();
        $repository->enregistrer($joueur);

        // When on le recharge pendant sa vie
        $retrouve = $repository->trouverActif(JoueurId::depuis(ControlledUuidGenerator::identifiant(1)), new \DateTimeImmutable('2026-12-20T13:00:00+00:00'));

        // Then c'est le meme joueur, instants (microsecondes comprises) et pseudo accentue conserves
        self::assertNotNull($retrouve);
        self::assertSame('Léa', $retrouve->pseudo()->valeur());
        self::assertEquals($joueur->creeLe(), $retrouve->creeLe());
        self::assertEquals($joueur->expireLe(), $retrouve->expireLe());
    }

    public function testUnJoueurExpireOuInconnuNEstPasRetrouve(): void
    {
        // Given un joueur qui expire a 20 h
        $repository = new JoueurPostgreSQLRepository($this->connexion());
        $repository->enregistrer(JoueurBuilder::unJoueur()->creeLe('2026-12-20T12:00:00+00:00')->build());
        $id = JoueurId::depuis(ControlledUuidGenerator::identifiant(1));

        // Then il est la a 19 h 59, plus la a 20 h pile (l'expiration est exclusive), et un inconnu n'est pas la
        self::assertNotNull($repository->trouverActif($id, new \DateTimeImmutable('2026-12-20T19:59:59+00:00')));
        self::assertNull($repository->trouverActif($id, new \DateTimeImmutable('2026-12-20T20:00:00+00:00')));
        self::assertNull($repository->trouverActif(JoueurId::depuis(ControlledUuidGenerator::identifiant(99)), new \DateTimeImmutable('2026-12-20T13:00:00+00:00')));
    }

    public function testReenregistrerRepousseLExpirationSansToucherAuPseudo(): void
    {
        // Given un joueur enregistre, puis prolonge
        $repository = new JoueurPostgreSQLRepository($this->connexion());
        $maintenant = new \DateTimeImmutable('2026-12-20T17:00:00+00:00');
        $repository->enregistrer(JoueurBuilder::unJoueur()->avecPseudo('Léa')->creeLe('2026-12-20T12:00:00+00:00')->build());
        $joueur = $repository->trouverActif(JoueurId::depuis(ControlledUuidGenerator::identifiant(1)), $maintenant);
        self::assertNotNull($joueur);
        self::assertTrue($joueur->prolonger($maintenant));

        // When on le reenregistre
        $repository->enregistrer($joueur);

        // Then une seule ligne, expiration a 01 h le lendemain, pseudo inchange
        self::assertSame(1, $this->compter('joueur'));
        $apres = $repository->trouverActif(JoueurId::depuis(ControlledUuidGenerator::identifiant(1)), $maintenant);
        self::assertSame('2026-12-21T01:00:00+00:00', $apres?->expireLe()->format(\DATE_ATOM));
        self::assertSame('Léa', $apres->pseudo()->valeur());
    }
    public function testUnJoueurRenommePuisReenregistreGardeLeNouveauPseudo(): void
    {
        // Given un joueur enregistre
        $repository = new JoueurPostgreSQLRepository($this->connexion());
        $repository->enregistrer(JoueurBuilder::unJoueur()->avecPseudo('Lea')->creeLe('2026-12-20T12:00:00+00:00')->build());
        $id = JoueurId::depuis(ControlledUuidGenerator::identifiant(1));
        $maintenant = new \DateTimeImmutable('2026-12-20T13:00:00+00:00');
        $joueur = $repository->trouverActif($id, $maintenant);
        self::assertNotNull($joueur);

        // When il se renomme et qu'on le reenregistre
        self::assertTrue($joueur->renommer(Pseudo::depuis('Léa la boss')));
        $repository->enregistrer($joueur);

        // Then la base a le nouveau pseudo, et toujours une seule ligne
        self::assertSame('Léa la boss', $repository->trouverActif($id, $maintenant)?->pseudo()->valeur());
        self::assertSame(1, $this->compter('joueur'));
    }

}
