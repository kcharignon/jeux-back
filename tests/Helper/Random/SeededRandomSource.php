<?php

declare(strict_types=1);

namespace App\Tests\Helper\Random;

use App\Shared\Domain\Interface\RandomSource;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Alea reproductible : la meme graine donne toujours la meme suite. */
final readonly class SeededRandomSource implements RandomSource
{
    private Randomizer $randomizer;

    public function __construct(int $graine = 1)
    {
        $this->randomizer = new Randomizer(new Mt19937($graine));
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
