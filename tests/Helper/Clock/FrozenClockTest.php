<?php

declare(strict_types=1);

namespace App\Tests\Helper\Clock;

use PHPUnit\Framework\TestCase;

final class FrozenClockTest extends TestCase
{
    public function testLeTempsNePassePasTousSeul(): void
    {
        // Given une horloge figee
        $horloge = new FrozenClock('2026-12-20T10:00:00+00:00');

        // When on la lit deux fois
        $premier = $horloge->maintenant();
        $second = $horloge->maintenant();

        // Then c'est le meme instant, en UTC
        self::assertEquals($premier, $second);
        self::assertSame('2026-12-20T10:00:00+00:00', $premier->format(\DATE_ATOM));
    }

    public function testElleAvanceSeulementQuandOnLeLuiDemande(): void
    {
        // Given une horloge figee
        $horloge = new FrozenClock('2026-12-20T10:00:00+00:00');

        // When on l'avance de 8 heures
        $horloge->avancerDe('8 hours');

        // Then elle indique 18 h
        self::assertSame('2026-12-20T18:00:00+00:00', $horloge->maintenant()->format(\DATE_ATOM));
    }
}
