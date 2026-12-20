<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistance;

/**
 * Les instants sont stockes en `timestamp` SANS fuseau, toujours en UTC (colonnes `*_le`) : une seule facon de les ecrire
 * et de les relire, dans tout le projet.
 */
final class InstantSql
{
    private const FORMAT = 'Y-m-d H:i:s.u';

    public static function versSql(\DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new \DateTimeZone('UTC'))->format(self::FORMAT);
    }

    public static function depuisSql(string $valeur): \DateTimeImmutable
    {
        $instant = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s.u', str_contains($valeur, '.') ? $valeur : $valeur.'.000000', new \DateTimeZone('UTC'));
        if (false === $instant) {
            throw new \UnexpectedValueException('Instant illisible en base.');
        }

        return $instant;
    }
}
