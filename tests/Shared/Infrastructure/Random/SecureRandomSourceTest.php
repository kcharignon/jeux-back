<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Random;

use App\Shared\Infrastructure\Random\SecureRandomSource;
use PHPUnit\Framework\TestCase;

final class SecureRandomSourceTest extends TestCase
{
    public function testLEntierResteDansLesBornesEtAtteintLesDeux(): void
    {
        // Given la source du systeme
        $source = new SecureRandomSource();

        // When on tire beaucoup d'entiers entre 1 et 3
        $vus = [];
        for ($i = 0; $i < 300; ++$i) {
            $vus[$source->entierEntre(1, 3)] = true;
        }

        // Then on n'est jamais sorti des bornes et on a vu chaque valeur
        $valeurs = array_keys($vus);
        sort($valeurs);
        self::assertSame([1, 2, 3], $valeurs);
    }

    public function testLeMelangeGardeExactementLesMemesElements(): void
    {
        // Given une liste
        $source = new SecureRandomSource();
        $liste = ['a', 'b', 'c', 'd', 'e'];

        // When on la melange
        $melangee = $source->melanger($liste);

        // Then rien n'est perdu ni ajoute
        sort($melangee);
        self::assertSame($liste, $melangee);
    }
}
