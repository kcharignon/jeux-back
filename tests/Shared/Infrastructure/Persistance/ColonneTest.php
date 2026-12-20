<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Persistance;

use App\Shared\Infrastructure\Persistance\Colonne;
use PHPUnit\Framework\TestCase;

final class ColonneTest extends TestCase
{
    public function testRendLaValeurDuBonType(): void
    {
        self::assertSame('Léa', Colonne::texte('Léa'));
        self::assertSame(8, Colonne::entier(8));
    }

    public function testRefuseUnAutreType(): void
    {
        foreach ([null, 12, true, 1.5, []] as $valeur) {
            try {
                Colonne::texte($valeur);
                self::fail('Une valeur qui n\'est pas du texte doit etre refusee.');
            } catch (\UnexpectedValueException) {
                $this->addToAssertionCount(1);
            }
        }
        foreach ([null, '8', 1.5, false] as $valeur) {
            try {
                Colonne::entier($valeur);
                self::fail('Une valeur qui n\'est pas un entier doit etre refusee.');
            } catch (\UnexpectedValueException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
