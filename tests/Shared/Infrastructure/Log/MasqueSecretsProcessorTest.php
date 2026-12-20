<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Log;

use App\Shared\Infrastructure\Log\MasqueSecretsProcessor;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;

final class MasqueSecretsProcessorTest extends TestCase
{
    public function testLUuidEtLEnteteBearerSontMasquesDansLeMessageEtLeContexte(): void
    {
        // Given un enregistrement de journal qui laisse echapper un uuid de joueur et un en-tete
        $uuid = '018f0000-0000-7000-8000-000000000001';
        $enregistrement = new LogRecord(
            new \DateTimeImmutable('2026-12-20T12:00:00+00:00'),
            'app',
            Level::Error,
            "Joueur $uuid refuse",
            ['en-tete' => "Bearer $uuid", 'imbrique' => ['x'], 'nombre' => 3],
        );

        // When le processeur passe
        $masque = (new MasqueSecretsProcessor())($enregistrement);

        // Then plus aucun uuid ni en-tete, le reste du contexte est intact
        self::assertSame('Joueur [uuid masque] refuse', $masque->message);
        self::assertSame(['en-tete' => 'Bearer [masque]', 'imbrique' => ['x'], 'nombre' => 3], $masque->context);
        self::assertStringNotContainsString($uuid, json_encode($masque->context, JSON_THROW_ON_ERROR).$masque->message);
    }
}
