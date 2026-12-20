<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Domain;

use App\Jeu\Domain\Service\AleaDeGraine;
use PHPUnit\Framework\TestCase;

final class AleaDeGraineTest extends TestCase
{
    public function testLaMemeGraineEtLaMemeEtapeDonnentLaMemeSuite(): void
    {
        // Given deux alea de meme graine et de meme etape
        $a = new AleaDeGraine(42, 3);
        $b = new AleaDeGraine(42, 3);

        // Then tirages et melanges sont identiques
        self::assertSame([$a->entierEntre(1, 1000), $a->entierEntre(1, 1000)], [$b->entierEntre(1, 1000), $b->entierEntre(1, 1000)]);
        self::assertSame($a->melanger(['a', 'b', 'c', 'd', 'e', 'f']), $b->melanger(['a', 'b', 'c', 'd', 'e', 'f']));
    }

    public function testUneAutreEtapeDonneUneAutreSuite(): void
    {
        $suite = static function (int $etape): array {
            $alea = new AleaDeGraine(42, $etape);

            return [$alea->entierEntre(1, 1_000_000), $alea->entierEntre(1, 1_000_000), $alea->entierEntre(1, 1_000_000)];
        };

        self::assertNotSame($suite(1), $suite(2));
    }

    public function testLeMelangeGardeLesMemesElements(): void
    {
        $melange = (new AleaDeGraine(7, 0))->melanger([1, 2, 3, 4, 5]);

        sort($melange);
        self::assertSame([1, 2, 3, 4, 5], $melange);
    }
}
