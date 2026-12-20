<?php

declare(strict_types=1);

namespace App\Tests\Helper\Uuid;

use PHPUnit\Framework\TestCase;

final class ControlledUuidGeneratorTest extends TestCase
{
    public function testRendLesIdentifiantsDansLOrdre(): void
    {
        // Given deux identifiants fournis
        $generateur = new ControlledUuidGenerator(ControlledUuidGenerator::identifiant(1), ControlledUuidGenerator::identifiant(2));

        // When on en tire deux
        $premier = $generateur->generer();
        $second = $generateur->generer();

        // Then ils sortent dans l'ordre, au format uuid v7
        self::assertSame('018f0000-0000-7000-8000-000000000001', $premier);
        self::assertSame('018f0000-0000-7000-8000-000000000002', $second);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $premier);
    }

    public function testEchoueQuandIlEnManque(): void
    {
        // Given un generateur vide
        $generateur = new ControlledUuidGenerator();

        // Then en tirer un echoue au lieu d'inventer un identifiant
        $this->expectException(\LogicException::class);
        $generateur->generer();
    }
}
