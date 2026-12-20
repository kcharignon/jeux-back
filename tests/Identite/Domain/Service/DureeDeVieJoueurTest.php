<?php

declare(strict_types=1);

namespace App\Tests\Identite\Domain\Service;

use App\Identite\Domain\Service\DureeDeVieJoueur;
use PHPUnit\Framework\TestCase;

final class DureeDeVieJoueurTest extends TestCase
{
    public function testLExpirationEstHuitHeuresPlusTard(): void
    {
        $instant = new \DateTimeImmutable('2026-12-20T23:00:00+00:00');

        self::assertSame('2026-12-21T07:00:00+00:00', DureeDeVieJoueur::expirationDepuis($instant)->format(\DATE_ATOM));
    }

    public function testLeSeuilEstQuatreHeuresStrictement(): void
    {
        $maintenant = new \DateTimeImmutable('2026-12-20T12:00:00+00:00');

        self::assertTrue(DureeDeVieJoueur::doitEtreProlonge(new \DateTimeImmutable('2026-12-20T15:59:59+00:00'), $maintenant));
        self::assertFalse(DureeDeVieJoueur::doitEtreProlonge(new \DateTimeImmutable('2026-12-20T16:00:00+00:00'), $maintenant));
        self::assertFalse(DureeDeVieJoueur::doitEtreProlonge(new \DateTimeImmutable('2026-12-20T20:00:00+00:00'), $maintenant));
    }
}
