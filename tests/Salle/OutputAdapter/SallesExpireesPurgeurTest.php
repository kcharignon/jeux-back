<?php

declare(strict_types=1);

namespace App\Tests\Salle\OutputAdapter;

use App\Salle\Infrastructure\Purge\SallesExpireesPurgeur;
use App\Salle\Infrastructure\Repository\SallePostgreSQLRepository;
use App\Tests\Helper\Base\DatabaseTestCase;
use App\Tests\Helper\Builder\SalleBuilder;
use App\Tests\Helper\Clock\FrozenClock;

final class SallesExpireesPurgeurTest extends DatabaseTestCase
{
    public function testSupprimeLesSallesExpireesAvecLeursMembresEtLaisseLesAutres(): void
    {
        // Given une salle creee a 4 h (expiree a midi) avec deux membres, et une salle creee a midi
        $repository = new SallePostgreSQLRepository($this->connexion(), new FrozenClock('2026-12-20T12:00:00+00:00'));
        $repository->enregistrer(SalleBuilder::uneSalle()->avecId(100)->avecCode('AAAAAA')->creeLe('2026-12-20T04:00:00+00:00')->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build());
        $repository->enregistrer(SalleBuilder::uneSalle()->avecId(101)->avecCode('BBBBBB')->avecMembre(3, 'Chloe')->build());

        // When on purge a midi pile (la premiere expire a ce moment, exclusif)
        $purgeur = new SallesExpireesPurgeur($this->connexion());
        $supprimees = $purgeur->purger(new \DateTimeImmutable('2026-12-20T12:00:00+00:00'));

        // Then une salle et ses deux membres sont partis, l'autre reste
        self::assertSame('salles', $purgeur->nom());
        self::assertSame(1, $supprimees);
        self::assertSame(1, $this->compter('salle'));
        self::assertSame(1, $this->compter('membre_salle'));
    }
}
