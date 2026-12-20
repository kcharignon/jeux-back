<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

/**
 * Cle de limiteur pour une adresse IP : un reseau IPv6 est compte par son prefixe /64 (une seule personne en possede des
 * milliards d'adresses), une IPv4 telle quelle, une IPv4 ecrite en IPv6 (`::ffff:1.2.3.4`) comme l'IPv4. Jamais `getClientIp()`
 * seul comme cle.
 */
final class CleAdresse
{
    public static function depuis(?string $adresse): string
    {
        $binaire = null === $adresse ? false : @inet_pton($adresse);
        if (false === $binaire) {
            return 'inconnue';
        }
        if (4 === strlen($binaire)) {
            return 'v4:'.$adresse;
        }
        if (str_starts_with($binaire, str_repeat("\0", 10)."\xff\xff")) {
            return 'v4:'.inet_ntop(substr($binaire, 12));
        }

        return 'v6:'.bin2hex(substr($binaire, 0, 8));
    }
}
