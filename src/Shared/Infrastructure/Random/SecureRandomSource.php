<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Random;

use App\Shared\Domain\Interface\RandomSource;
use Random\Randomizer;

/** Alea cryptographique du systeme (le code d'une salle est un secret d'invitation : il ne doit pas se deviner). */
final readonly class SecureRandomSource implements RandomSource
{
    private Randomizer $randomizer;

    public function __construct()
    {
        $this->randomizer = new Randomizer();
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
