<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Realtime;

use Doctrine\DBAL\Exception\ConnectionLost;

/**
 * La base a ferme la connexion du processus (redemarrage, `pg_terminate_backend`) : DBAL la rouvre seul a la requete suivante
 * (spike JB-002). La coupure arrive a la premiere requete SQL, avant tout effet : on rejoue UNE fois, pas plus.
 */
final class Reessai
{
    /**
     * @template T
     *
     * @param \Closure(): T $travail
     *
     * @return T
     */
    public static function uneFoisSiBaseCoupee(\Closure $travail): mixed
    {
        try {
            return $travail();
        } catch (ConnectionLost) {
            return $travail();
        }
    }
}
