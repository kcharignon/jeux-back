<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Service;

use App\Shared\Domain\Interface\RandomSource;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * L'alea d'une etape de partie : la graine de la partie et le numero de l'etape donnent toujours la meme suite, donc une
 * partie se rejoue a l'identique depuis sa graine et son journal. La graine ne sort jamais du serveur.
 */
final readonly class AleaDeGraine implements RandomSource
{
    private Randomizer $randomizer;

    public function __construct(int $graine, int $etape)
    {
        // Une suite par etape : jouer l'etape 7 ne depend pas du nombre de tirages faits aux etapes precedentes.
        $this->randomizer = new Randomizer(new Mt19937(($graine * 31 + $etape) & 0x7FFFFFFF));
    }

    public function entierEntre(int $min, int $max): int
    {
        return $this->randomizer->getInt($min, $max);
    }

    public function melanger(array $elements): array
    {
        return $this->randomizer->shuffleArray($elements);
    }
}
