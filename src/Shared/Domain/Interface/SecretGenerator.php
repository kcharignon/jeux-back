<?php

declare(strict_types=1);

namespace App\Shared\Domain\Interface;

/**
 * Source de secrets imprevisibles (tickets WebSocket). Distincte de `RandomSource`, qui sert au jeu (rejouable, graine) :
 * un secret ne doit JAMAIS etre rejouable, donc aucune graine, aucun double deterministe hors des tests.
 */
interface SecretGenerator
{
    /** 32 octets aleatoires du systeme, en base64url sans remplissage (43 caracteres). */
    public function generer(): string;
}
