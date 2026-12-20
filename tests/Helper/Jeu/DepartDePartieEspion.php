<?php

declare(strict_types=1);

namespace App\Tests\Helper\Jeu;

use App\Salle\Application\Port\DepartDePartie;
use App\Tests\Helper\InMemoryRepository\SalleInMemoryRepository;

/** Double du port `DepartDePartie` : garde les departs, et ce que la salle valait quand le jeu a ete prevenu. */
final class DepartDePartieEspion implements DepartDePartie
{
    /** @var list<array{partieId: string, membreId: string, pseudosDeLaSalle: list<string>}> */
    private array $departs = [];

    public function __construct(private readonly ?SalleInMemoryRepository $salles = null, private readonly string $code = 'K7M2QX')
    {
    }

    public function partir(string $partieId, string $membreId): void
    {
        $this->departs[] = ['partieId' => $partieId, 'membreId' => $membreId, 'pseudosDeLaSalle' => $this->salles?->pseudos($this->code) ?? []];
    }

    /** @return list<array{partieId: string, membreId: string, pseudosDeLaSalle: list<string>}> */
    public function departs(): array
    {
        return $this->departs;
    }
}
