<?php

declare(strict_types=1);

namespace App\Tests\Salle\OutputAdapter;

use App\Salle\Domain\Model\CodeSalle;
use App\Salle\Domain\Model\JoueurId;
use App\Salle\Domain\Model\MembreId;
use App\Salle\Domain\Model\Pseudo;
use App\Salle\Infrastructure\Loader\JournalSallePostgreSQLLoader;
use App\Salle\Infrastructure\Repository\SallePostgreSQLRepository;
use App\Tests\Helper\Base\DatabaseTestCase;
use App\Tests\Helper\Builder\SalleBuilder;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;

final class JournalSallePostgreSQLLoaderTest extends DatabaseTestCase
{
    private const MIDI = '2026-12-20T12:00:00+00:00';

    public function testUnMembreLitLaSuiteDuJournalDansLOrdreEtSansUuid(): void
    {
        // Given une salle ou Bruno arrive puis se renomme (deux evenements, seq 1 et 2)
        $this->enregistrerSalleAvecDeuxEvenements();

        // When Lea lit depuis le debut, puis depuis 1
        $tout = $this->loader()->lire('k7m2qx', ControlledUuidGenerator::identifiant(1), 0, new \DateTimeImmutable(self::MIDI));
        $suite = $this->loader()->lire('K7M2QX', ControlledUuidGenerator::identifiant(1), 1, new \DateTimeImmutable(self::MIDI));

        // Then les evenements arrivent dans l'ordre, avec leurs donnees publiques et l'heure, et le seq courant
        self::assertNotNull($tout);
        self::assertTrue($tout->demandeurEstMembre);
        self::assertSame(2, $tout->seq);
        self::assertSame([1, 2], array_map(static fn ($e): int => $e->seq, $tout->evenements));
        self::assertSame(['membre.arrive', 'membre.renomme'], array_map(static fn ($e): string => $e->type, $tout->evenements));
        self::assertEquals(['membreId' => 'MEMBREAC', 'pseudo' => 'Bruno le grand'], $tout->evenements[1]->donnees);
        self::assertSame('2026-12-20T12:00:00+00:00', $tout->evenements[1]->creeLe);
        self::assertNotNull($suite);
        self::assertSame([2], array_map(static fn ($e): int => $e->seq, $suite->evenements));
        self::assertStringNotContainsString('018f0000', json_encode($tout, \JSON_THROW_ON_ERROR));
    }

    public function testUnNonMembreNeRecoitAucunEvenement(): void
    {
        $this->enregistrerSalleAvecDeuxEvenements();

        $journal = $this->loader()->lire('K7M2QX', ControlledUuidGenerator::identifiant(9), 0, new \DateTimeImmutable(self::MIDI));

        self::assertNotNull($journal);
        self::assertFalse($journal->demandeurEstMembre);
        self::assertSame(2, $journal->seq);
        self::assertSame([], $journal->evenements);
    }

    public function testUneSalleInconnueExpireeOuUnCodeMalFormeSontNull(): void
    {
        $this->enregistrerSalleAvecDeuxEvenements();
        $joueur = ControlledUuidGenerator::identifiant(1);

        self::assertNull($this->loader()->lire('ZZZZZZ', $joueur, 0, new \DateTimeImmutable(self::MIDI)));
        self::assertNull($this->loader()->lire('pas un code', $joueur, 0, new \DateTimeImmutable(self::MIDI)));
        self::assertNull($this->loader()->lire('K7M2QX', $joueur, 0, new \DateTimeImmutable('2026-12-20T20:00:00+00:00')), 'la salle expire a 20 h');
    }

    private function enregistrerSalleAvecDeuxEvenements(): void
    {
        $repository = new SallePostgreSQLRepository($this->connexion(), new FrozenClock(self::MIDI));
        $repository->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());
        $salle = $repository->trouverParCode(CodeSalle::depuis('K7M2QX'), new \DateTimeImmutable(self::MIDI));
        self::assertNotNull($salle);
        $salle->rejoindre(JoueurId::depuis(ControlledUuidGenerator::identifiant(2)), Pseudo::depuis('Bruno'), MembreId::depuis('MEMBREAC'), new \DateTimeImmutable(self::MIDI));
        $salle->renommer(JoueurId::depuis(ControlledUuidGenerator::identifiant(2)), Pseudo::depuis('Bruno le grand'));
        $repository->enregistrer($salle);
    }

    private function loader(): JournalSallePostgreSQLLoader
    {
        return new JournalSallePostgreSQLLoader($this->connexion());
    }
}
