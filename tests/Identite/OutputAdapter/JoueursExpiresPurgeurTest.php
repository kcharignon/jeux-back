<?php

declare(strict_types=1);

namespace App\Tests\Identite\OutputAdapter;

use App\Identite\Infrastructure\Purge\JoueursExpiresPurgeur;
use App\Identite\Infrastructure\Repository\JoueurPostgreSQLRepository;
use App\Tests\Helper\Base\DatabaseTestCase;
use App\Tests\Helper\Builder\JoueurBuilder;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;

final class JoueursExpiresPurgeurTest extends DatabaseTestCase
{
    public function testSupprimeLesJoueursExpiresEtLaisseLesAutres(): void
    {
        // Given un joueur cree a 4 h (expire a midi) et un joueur cree a midi
        $repository = new JoueurPostgreSQLRepository($this->connexion());
        $repository->enregistrer(JoueurBuilder::unJoueur()->avecId(ControlledUuidGenerator::identifiant(1))->creeLe('2026-12-20T04:00:00+00:00')->build());
        $repository->enregistrer(JoueurBuilder::unJoueur()->avecId(ControlledUuidGenerator::identifiant(2))->avecPseudo('Bruno')->creeLe('2026-12-20T12:00:00+00:00')->build());

        // When on purge a midi pile
        $purgeur = new JoueursExpiresPurgeur($this->connexion());
        $supprimes = $purgeur->purger(new \DateTimeImmutable('2026-12-20T12:00:00+00:00'));

        // Then le premier est parti, le second reste
        self::assertSame('joueurs', $purgeur->nom());
        self::assertSame(1, $supprimes);
        self::assertSame(1, $this->compter('joueur'));
    }
}
