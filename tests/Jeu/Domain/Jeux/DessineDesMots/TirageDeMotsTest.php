<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Domain\Jeux\DessineDesMots;

use App\Jeu\Domain\Jeux\DessineDesMots\TirageDeMots;
use App\Tests\Helper\Random\SeededRandomSource;
use PHPUnit\Framework\TestCase;

final class TirageDeMotsTest extends TestCase
{
    public function testTroisMotsToujoursDistinctsEtDuDictionnaire(): void
    {
        // Given un petit dictionnaire (plus petit que le nombre de tirages ne le laisserait croire)
        $poids = ['chat' => 1, 'chien' => 1, 'maison' => 3, 'arbre' => 1, 'jet-ski' => 2];
        $alea = new SeededRandomSource(11);

        // When on tire cent fois trois mots
        for ($i = 0; $i < 100; ++$i) {
            $mots = TirageDeMots::tirer($poids, 3, $alea);

            // Then trois mots distincts, tous au dictionnaire
            self::assertCount(3, $mots);
            self::assertCount(3, array_unique($mots));
            self::assertSame([], array_diff($mots, array_keys($poids)));
        }
    }

    public function testUnMotDix_FoisPlusLourdSortEnvironDixFoisPlusSouvent(): void
    {
        // Given un mot de poids 10 parmi dix mots de poids 1, un seul mot tire a chaque fois
        $poids = ['lourd' => 10] + array_combine(array_map(static fn (int $i): string => 'leger'.$i, range(1, 10)), array_fill(0, 10, 1));
        $alea = new SeededRandomSource(2026);

        // When on tire 20 000 fois (graine fixe : le test est stable)
        $sorties = [];
        for ($i = 0; $i < 20_000; ++$i) {
            $mot = TirageDeMots::tirer($poids, 1, $alea)[0];
            $sorties[$mot] = ($sorties[$mot] ?? 0) + 1;
        }

        // Then « lourd » sort pres de la moitie du temps (10 / 20) et chaque leger pres de 5 % : rapport proche de 10
        $legerMoyen = (array_sum($sorties) - $sorties['lourd']) / 10;
        self::assertEqualsWithDelta(0.5, $sorties['lourd'] / 20_000, 0.02);
        self::assertEqualsWithDelta(10.0, $sorties['lourd'] / $legerMoyen, 1.0);
    }

    public function testSansRemiseUnMotLourdNeSortQuUneFoisParTirage(): void
    {
        // Given un mot si lourd qu'il sortirait presque toujours en premier
        $poids = ['enorme' => 1000, 'a' => 1, 'b' => 1, 'c' => 1];

        // When on tire trois mots
        $mots = TirageDeMots::tirer($poids, 3, new SeededRandomSource(5));

        // Then il n'y est qu'une fois, et les deux autres viennent des legers
        self::assertCount(3, array_unique($mots));
        self::assertContains('enorme', $mots);
    }

    public function testLeTirageSeRejoueAvecLaMemeGraine(): void
    {
        $poids = array_combine(array_map(static fn (int $i): string => 'mot'.$i, range(1, 50)), range(1, 50));

        self::assertSame(
            TirageDeMots::tirer($poids, 3, new SeededRandomSource(9)),
            TirageDeMots::tirer($poids, 3, new SeededRandomSource(9)),
        );
    }

    public function testUnDictionnaireTropPetitEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TirageDeMots::tirer(['chat' => 1, 'chien' => 1], 3, new SeededRandomSource(1));
    }
}
