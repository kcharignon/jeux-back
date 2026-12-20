<?php

declare(strict_types=1);

namespace App\Tests\Shared\Fixture;

use App\Shared\Domain\Exception\ExceptionMetier;

/** Exception metier d'exemple pour les tests de Shared (un vrai agregat aurait la sienne : `SalleException`). */
final class ExempleException extends ExceptionMetier
{
    public static function pleine(): self
    {
        return new self('SALLE_PLEINE');
    }

    public static function codeInconnu(): self
    {
        return new self('CODE_QUI_NEXISTE_PAS');
    }
}
