<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Domain\Jeux\DessineDesMots;

use App\Jeu\Domain\Jeux\DessineDesMots\Bareme;
use PHPUnit\Framework\TestCase;

final class BaremeTest extends TestCase
{
    public function testLExempleDeLaRegleADeuxTroisDevineurs(): void
    {
        // Given trois devineurs qui trouvent a 3 s, 12 s et 27 s
        $points = array_map(Bareme::pointsDuDevineur(...), [3_000, 12_000, 27_000]);

        // Then 92, 68 et 28 points ; le dessinateur gagne la moitie de la somme : 94
        self::assertSame([92, 68, 28], $points);
        self::assertSame(94, Bareme::pointsDuDessinateur($points));
    }

    public function testCentPointsToutDeSuiteVingtAuDernierMomentEtLeTempsEstBorne(): void
    {
        self::assertSame(100, Bareme::pointsDuDevineur(0));
        self::assertSame(20, Bareme::pointsDuDevineur(30_000));
        self::assertSame(100, Bareme::pointsDuDevineur(-500), 'un instant negatif (horloge) ne donne pas plus que le maximum');
        self::assertSame(20, Bareme::pointsDuDevineur(45_000), 'passe le delai, le minimum');
    }

    public function testPlusOnDevineVitePlusOnGagne(): void
    {
        $precedent = PHP_INT_MAX;
        for ($ms = 0; $ms <= 30_000; $ms += 500) {
            $points = Bareme::pointsDuDevineur($ms);
            self::assertLessThanOrEqual($precedent, $points);
            $precedent = $points;
        }
    }

    public function testSansDevineurLeDessinateurNeGagneRien(): void
    {
        self::assertSame(0, Bareme::pointsDuDessinateur([]));
        self::assertSame(10, Bareme::pointsDuDessinateur([20, 1]), 'arrondi en bas : (20 + 1) / 2');
    }
}
