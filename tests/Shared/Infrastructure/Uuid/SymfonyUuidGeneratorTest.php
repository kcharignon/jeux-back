<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Uuid;

use App\Shared\Infrastructure\Uuid\SymfonyUuidGenerator;
use PHPUnit\Framework\TestCase;

final class SymfonyUuidGeneratorTest extends TestCase
{
    public function testRendUnUuidV7CanoniqueEtUnique(): void
    {
        // Given le generateur du serveur
        $generateur = new SymfonyUuidGenerator();

        // When on tire deux identifiants
        $premier = $generateur->generer();
        $second = $generateur->generer();

        // Then ce sont des uuid v7 (version 7, variante RFC), en minuscules, differents
        $format = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';
        self::assertMatchesRegularExpression($format, $premier);
        self::assertMatchesRegularExpression($format, $second);
        self::assertNotSame($premier, $second);
    }
}
