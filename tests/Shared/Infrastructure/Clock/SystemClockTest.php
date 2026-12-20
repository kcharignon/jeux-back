<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Clock;

use App\Shared\Infrastructure\Clock\SystemClock;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class SystemClockTest extends TestCase
{
    public function testRendLInstantDeLHorlogeEnUtc(): void
    {
        // Given une horloge de Symfony reglee sur un fuseau qui n'est pas UTC
        $horloge = new SystemClock(new MockClock('2026-12-20 10:00:00', 'Europe/Paris'));

        // When on lit l'heure
        $maintenant = $horloge->maintenant();

        // Then c'est le meme instant (10 h a Paris = 9 h UTC en decembre), exprime en UTC
        self::assertSame('2026-12-20T09:00:00+00:00', $maintenant->format(\DATE_ATOM));
    }

    public function testEstUnDateTimeImmutablePur(): void
    {
        // Given l'horloge du systeme
        $horloge = new SystemClock(new MockClock());

        // Then l'instant rendu est un DateTimeImmutable (pas un DatePoint de Symfony)
        self::assertSame(\DateTimeImmutable::class, $horloge->maintenant()::class);
    }
}
