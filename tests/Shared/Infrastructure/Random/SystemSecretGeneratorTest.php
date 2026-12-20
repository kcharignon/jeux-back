<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Random;

use App\Shared\Infrastructure\Random\SystemSecretGenerator;
use PHPUnit\Framework\TestCase;

final class SystemSecretGeneratorTest extends TestCase
{
    public function testRend32OctetsEnBase64urlEtNeSeRepetePas(): void
    {
        // Given le generateur du systeme
        $generateur = new SystemSecretGenerator();

        // When on tire 50 secrets
        $secrets = array_map(static fn (): string => $generateur->generer(), range(1, 50));

        // Then chacun fait 43 caracteres base64url (sans remplissage), et tous sont differents
        foreach ($secrets as $secret) {
            self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $secret);
        }
        self::assertCount(50, array_unique($secrets));
    }
}
