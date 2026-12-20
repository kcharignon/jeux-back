<?php

declare(strict_types=1);

namespace App\Tests\Salle\Domain\Model;

use App\Salle\Domain\Exception\SalleException;
use App\Salle\Domain\Model\Pseudo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PseudoTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pseudosValides(): iterable
    {
        yield 'ordinaire' => ['Lea', 'Lea'];
        yield 'deux caracteres' => ['Jo', 'Jo'];
        yield 'vingt caracteres' => [str_repeat('é', 20), str_repeat('é', 20)];
        yield 'bords retires, espaces reduits' => ["  Lea \u{00A0}  Marie ", 'Lea Marie'];
        yield 'accent decompose recompose' => ["Le\u{0301}a", "L\u{00E9}a"];
    }

    #[DataProvider('pseudosValides')]
    public function testUnPseudoValideEstNormalise(string $saisie, string $attendu): void
    {
        self::assertSame($attendu, Pseudo::depuis($saisie)->valeur());
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function pseudosInvalides(): iterable
    {
        yield 'absent' => [null];
        yield 'vide' => [''];
        yield 'un caractere' => ['a'];
        yield 'vingt et un caracteres' => [str_repeat('a', 21)];
        yield 'tabulation' => ["Lea\tB"];
        yield 'zero-largeur' => ["Le\u{200B}a"];
        yield 'octets invalides' => ["\xC3\x28ab"];
    }

    #[DataProvider('pseudosInvalides')]
    public function testUnPseudoInvalideEstRefuseAvecSonCode(?string $saisie): void
    {
        try {
            Pseudo::depuis($saisie);
            self::fail('PSEUDO_INVALIDE attendu.');
        } catch (SalleException $exception) {
            self::assertSame('PSEUDO_INVALIDE', $exception->codeErreur());
        }
    }

    public function testLaCleIgnoreCasseEtAccents(): void
    {
        self::assertSame(Pseudo::depuis('Léa')->cle(), Pseudo::depuis('LEA')->cle());
        self::assertNotSame(Pseudo::depuis('Léa')->cle(), Pseudo::depuis('Léa2')->cle());
    }
}
