<?php

declare(strict_types=1);

namespace App\Identite\Domain\Exception;

use App\Shared\Domain\Exception\ExceptionMetier;

final class JoueurException extends ExceptionMetier
{
    /** Pseudo absent, trop court ou trop long, ou avec un caractere invisible ou de controle (ADR 0007 point 7). */
    public static function pseudoInvalide(): self
    {
        return new self('PSEUDO_INVALIDE');
    }

    /** Joueur inconnu ou expire, ou ticket WebSocket mal forme, inconnu, deja utilise ou expire : pour l'appelant, c'est « non authentifie ». */
    public static function inconnu(): self
    {
        return new self('NON_AUTHENTIFIE');
    }
}
