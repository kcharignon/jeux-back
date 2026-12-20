<?php

declare(strict_types=1);

namespace App\Salle\Domain\Exception;

use App\Shared\Domain\Exception\ExceptionMetier;

/** Une methode statique par cas : le code est celui du contrat (`CodeErreur`), le front le traduit. */
final class SalleException extends ExceptionMetier
{
    /** Code mal forme, inconnu, expire ou supprime : pour l'appelant, c'est la meme chose. */
    public static function introuvable(): self
    {
        return new self('SALLE_INTROUVABLE');
    }

    /** La salle existe mais le joueur n'en est pas membre. */
    public static function pasDansLaSalle(): self
    {
        return new self('PAS_DANS_LA_SALLE');
    }

    public static function pleine(): self
    {
        return new self('SALLE_PLEINE');
    }

    /** Un autre membre a deja ce pseudo (casse, accents et caracteres invisibles ignores). */
    public static function pseudoDejaPris(): self
    {
        return new self('PSEUDO_DEJA_PRIS');
    }

    public static function pseudoInvalide(): self
    {
        return new self('PSEUDO_INVALIDE');
    }
}
