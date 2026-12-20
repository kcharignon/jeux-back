<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Persistance;

use App\Shared\Infrastructure\Persistance\InstantSql;
use PHPUnit\Framework\TestCase;

final class InstantSqlTest extends TestCase
{
    public function testUnInstantEstEcritEnUtcAvecLesMicrosecondes(): void
    {
        // Given 14 h 30 a Paris (UTC+1 en decembre), avec des microsecondes
        $instant = new \DateTimeImmutable('2026-12-20T14:30:15.123456+01:00');

        // Then la base recoit 13 h 30 UTC
        self::assertSame('2026-12-20 13:30:15.123456', InstantSql::versSql($instant));
    }

    public function testLaLectureRendUnInstantUtcAvecOuSansMicrosecondes(): void
    {
        $avec = InstantSql::depuisSql('2026-12-20 13:30:15.123456');
        $sans = InstantSql::depuisSql('2026-12-20 13:30:15');

        self::assertSame('2026-12-20T13:30:15.123456+00:00', $avec->format('Y-m-d\TH:i:s.uP'));
        self::assertSame('2026-12-20T13:30:15.000000+00:00', $sans->format('Y-m-d\TH:i:s.uP'));
    }

    public function testUnTexteIllisibleEstUneErreur(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        InstantSql::depuisSql('pas une date');
    }
}
