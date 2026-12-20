<?php

declare(strict_types=1);

namespace App\Tests\Helper\Random;

use PHPUnit\Framework\TestCase;

final class SeededRandomSourceTest extends TestCase
{
    public function testLaMemeGraineDonneLaMemeSuite(): void
    {
        // Given deux sources avec la meme graine
        $a = new SeededRandomSource(42);
        $b = new SeededRandomSource(42);

        // When on tire des entiers et un melange
        $suiteA = [$a->entierEntre(0, 1000), $a->entierEntre(0, 1000), $a->melanger([1, 2, 3, 4, 5, 6])];
        $suiteB = [$b->entierEntre(0, 1000), $b->entierEntre(0, 1000), $b->melanger([1, 2, 3, 4, 5, 6])];

        // Then les deux suites sont identiques
        self::assertSame($suiteA, $suiteB);
    }
}
