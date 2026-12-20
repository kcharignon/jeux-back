<?php

declare(strict_types=1);

namespace App\Tests\Helper\InMemoryLoader;

use App\Salle\Application\Loader\JournalSalleLoader;
use App\Salle\Application\Query\LireEvenementsSalle\JournalSalleDTO;

/** Double idiot : rend ce que le test a programme et note ses appels. Le filtre `seq > depuisSeq` et l'acces sont le travail du vrai Loader. */
final class JournalSalleInMemoryLoader implements JournalSalleLoader
{
    private ?JournalSalleDTO $journal = null;
    /** @var list<array{string, string, int, \DateTimeImmutable}> */
    private array $appels = [];

    public function programmer(?JournalSalleDTO $journal): void
    {
        $this->journal = $journal;
    }

    public function lire(string $code, string $joueurId, int $depuisSeq, \DateTimeImmutable $maintenant): ?JournalSalleDTO
    {
        $this->appels[] = [$code, $joueurId, $depuisSeq, $maintenant];

        return $this->journal;
    }

    /** @return list<array{string, string, int, \DateTimeImmutable}> */
    public function appels(): array
    {
        return $this->appels;
    }
}
