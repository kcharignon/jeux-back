<?php

declare(strict_types=1);

namespace App\Shared\Domain\Interface;

/**
 * Source d'alea. Le domaine n'appelle jamais `random_int()` ni `shuffle()` (ADR 0002 point 5) : un code de salle,
 * un tirage de cartes ou un ordre de jeu doivent pouvoir etre rejoues a l'identique par un test.
 */
interface RandomSource
{
    /** Entier uniforme dans [$min, $max], bornes comprises. */
    public function entierEntre(int $min, int $max): int;

    /**
     * Les memes elements dans un ordre tire au hasard.
     *
     * @template T
     *
     * @param list<T> $elements
     *
     * @return list<T>
     */
    public function melanger(array $elements): array;
}
