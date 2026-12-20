<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistance;

/** Relit une colonne rendue par DBAL (type `mixed`) : un type inattendu est une erreur de schema, pas une valeur a deviner. */
final class Colonne
{
    public static function texte(mixed $valeur): string
    {
        if (!is_string($valeur)) {
            throw new \UnexpectedValueException('Colonne de texte attendue.');
        }

        return $valeur;
    }

    public static function entier(mixed $valeur): int
    {
        if (!is_int($valeur)) {
            throw new \UnexpectedValueException('Colonne entiere attendue.');
        }

        return $valeur;
    }
}
