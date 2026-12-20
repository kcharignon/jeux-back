<?php

declare(strict_types=1);

namespace App\Tests\Shared\Domain;

use App\Tests\Shared\Fixture\ExempleException;
use PHPUnit\Framework\TestCase;

final class ExceptionMetierTest extends TestCase
{
    public function testPorteSonCodeStableEtNeRevelePasDeDonnee(): void
    {
        // Given une exception metier d'exemple, creee par une methode nommee
        $exception = ExempleException::pleine();

        // Then son code est stable et son message est ce code
        self::assertSame('SALLE_PLEINE', $exception->codeErreur());
        self::assertSame('SALLE_PLEINE', $exception->getMessage());
    }
}
