<?php

declare(strict_types=1);

namespace App\Tests\Salle\Application\Query\LireEvenementsSalle;

use App\Salle\Application\Query\LireEvenementsSalle\EvenementSalleDTO;
use App\Salle\Application\Query\LireEvenementsSalle\JournalSalleDTO;
use App\Salle\Application\Query\LireEvenementsSalle\LireEvenementsSalleQuery;
use App\Salle\Application\Query\LireEvenementsSalle\LireEvenementsSalleQueryHandler;
use App\Salle\Domain\Exception\SalleException;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryLoader\JournalSalleInMemoryLoader;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class LireEvenementsSalleQueryHandlerTest extends TestCase
{
    private JournalSalleInMemoryLoader $journal;

    protected function setUp(): void
    {
        $this->journal = new JournalSalleInMemoryLoader();
    }

    public function testRendLaSuiteDuJournalSansTrouEtLaTransmetTelle(): void
    {
        // Given un journal a 5 evenements dont le client connait les 3 premiers
        $this->journal->programmer(new JournalSalleDTO(5, true, [$this->evenement(4), $this->evenement(5)]));

        // When il demande la suite depuis 3
        $dto = $this->lire(3);

        // Then il recoit 4 et 5, sans instantane ; la question est transmise telle quelle (code, joueur, seq, heure)
        self::assertSame(5, $dto->seq);
        self::assertFalse($dto->instantaneRequis);
        self::assertSame([4, 5], array_map(static fn (EvenementSalleDTO $e): int => $e->seq, $dto->evenements));
        self::assertEquals([['k7m2qx', ControlledUuidGenerator::identifiant(2), 3, new \DateTimeImmutable('2026-12-20T12:00:00+00:00')]], $this->journal->appels());
    }

    public function testUnClientAJourNeRecoitRien(): void
    {
        $this->journal->programmer(new JournalSalleDTO(5, true, []));

        $dto = $this->lire(5);

        self::assertSame(5, $dto->seq);
        self::assertFalse($dto->instantaneRequis);
        self::assertSame([], $dto->evenements);
    }

    public function testUnClientTropEnRetardOuEnAvanceDoitRelireLaSalle(): void
    {
        // Given un journal purge : il commence a 3 alors que le client en est a 1 (le 2 manque)
        $this->journal->programmer(new JournalSalleDTO(5, true, [$this->evenement(3), $this->evenement(4), $this->evenement(5)]));
        self::assertTrue($this->lire(1)->instantaneRequis);
        self::assertSame([], $this->lire(1)->evenements);

        // Un journal vide alors que la salle est plus loin : meme chose
        $this->journal->programmer(new JournalSalleDTO(5, true, []));
        self::assertTrue($this->lire(2)->instantaneRequis);

        // Un client « en avance » (salle refaite sous le meme code) aussi
        self::assertTrue($this->lire(9)->instantaneRequis);
    }

    public function testUnSeqNegatifVautZero(): void
    {
        $this->journal->programmer(new JournalSalleDTO(1, true, [$this->evenement(1)]));

        $dto = $this->lire(-4);

        self::assertFalse($dto->instantaneRequis);
        self::assertSame([1], array_map(static fn (EvenementSalleDTO $e): int => $e->seq, $dto->evenements));
        self::assertSame(0, $this->journal->appels()[0][2]);
    }

    public function testUneSalleInconnueOuExpireeEstIntrouvable(): void
    {
        $this->journal->programmer(null);

        $this->attendre('SALLE_INTROUVABLE', fn () => $this->lire(0));
    }

    public function testUnNonMembreNeVoitRienEtRecoitPasDansLaSalle(): void
    {
        $this->journal->programmer(new JournalSalleDTO(5, false, []));

        $this->attendre('PAS_DANS_LA_SALLE', fn () => $this->lire(0));
    }

    private function lire(int $depuis): \App\Salle\Application\Query\LireEvenementsSalle\EvenementsSalleDTO
    {
        return (new LireEvenementsSalleQueryHandler($this->journal, new FrozenClock('2026-12-20T12:00:00+00:00')))(
            new LireEvenementsSalleQuery('k7m2qx', ControlledUuidGenerator::identifiant(2), $depuis),
        );
    }

    private function evenement(int $seq): EvenementSalleDTO
    {
        return new EvenementSalleDTO($seq, 'membre.renomme', ['membreId' => 'MEMBREAB', 'pseudo' => 'Lea'], '2026-12-20T12:00:00+00:00');
    }

    private function attendre(string $code, callable $action): void
    {
        try {
            $action();
            self::fail($code.' attendu.');
        } catch (SalleException $exception) {
            self::assertSame($code, $exception->codeErreur());
        }
    }
}
