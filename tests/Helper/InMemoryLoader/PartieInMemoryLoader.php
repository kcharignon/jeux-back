<?php

declare(strict_types=1);

namespace App\Tests\Helper\InMemoryLoader;

use App\Jeu\Application\Loader\PartieLoader;
use App\Jeu\Application\Query\LirePartie\EvenementPartieDTO;
use App\Jeu\Application\Query\LirePartie\PartieBruteDTO;
use App\Jeu\Application\Query\ListerPartiesEchues\PartieEchueDTO;

/** Double idiot : rend la partie, les evenements et les echeances programmes, et retient ses appels (jamais de filtre : c'est le travail du SQL). */
final class PartieInMemoryLoader implements PartieLoader
{
    /** @var list<array{string, string, int, int}> */
    private array $appelsEvenements = [];
    private ?\DateTimeImmutable $echuesA = null;

    /**
     * @param list<EvenementPartieDTO> $evenements
     * @param list<PartieEchueDTO>     $echues
     */
    public function __construct(private readonly ?PartieBruteDTO $partie = null, private readonly array $evenements = [], private readonly array $echues = [])
    {
    }

    public function lire(string $partieId): ?PartieBruteDTO
    {
        return $this->partie?->id === $partieId ? $this->partie : null;
    }

    public function evenementsVisibles(string $partieId, string $membreId, int $apres, int $jusqua): array
    {
        $this->appelsEvenements[] = [$partieId, $membreId, $apres, $jusqua];

        return $this->evenements;
    }

    public function echues(\DateTimeImmutable $maintenant, int $limite): array
    {
        $this->echuesA = $maintenant;

        return array_slice($this->echues, 0, $limite);
    }

    /** @return list<array{string, string, int, int}> */
    public function appelsEvenements(): array
    {
        return $this->appelsEvenements;
    }

    public function echuesA(): ?\DateTimeImmutable
    {
        return $this->echuesA;
    }
}
