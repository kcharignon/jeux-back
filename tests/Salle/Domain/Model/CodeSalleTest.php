<?php

declare(strict_types=1);

namespace App\Tests\Salle\Domain\Model;

use App\Salle\Domain\Exception\SalleException;
use App\Salle\Domain\Model\CodeSalle;
use App\Tests\Helper\Random\SeededRandomSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CodeSalleTest extends TestCase
{
    public function testUnCodeTireAsixCaracteresDeLAlphabetSansLesCaracteresAmbigus(): void
    {
        // Given beaucoup de tirages
        $alea = new SeededRandomSource(42);

        for ($i = 0; $i < 500; ++$i) {
            // When on tire un code
            $code = CodeSalle::tirer($alea)->valeur();

            // Then 6 caracteres, tous dans l'alphabet, jamais I, L, O, 0 ni 1
            self::assertSame(6, strlen($code));
            self::assertMatchesRegularExpression('/^[ABCDEFGHJKMNPQRSTUVWXYZ2-9]{6}$/D', $code);
            self::assertDoesNotMatchRegularExpression('/[ILO01]/', $code);
        }
    }

    public function testLeTirageEstRejouableAvecLaMemeGraine(): void
    {
        self::assertSame(CodeSalle::tirer(new SeededRandomSource(7))->valeur(), CodeSalle::tirer(new SeededRandomSource(7))->valeur());
        self::assertNotSame(CodeSalle::tirer(new SeededRandomSource(7))->valeur(), CodeSalle::tirer(new SeededRandomSource(8))->valeur());
    }

    public function testToutLAlphabetEstAtteignable(): void
    {
        // Given assez de tirages pour voir les 31 caracteres
        $alea = new SeededRandomSource(1);
        $vus = [];
        for ($i = 0; $i < 400; ++$i) {
            foreach (str_split(CodeSalle::tirer($alea)->valeur()) as $caractere) {
                $vus[$caractere] = true;
            }
        }

        // Then rien n'est exclu par erreur
        self::assertCount(31, $vus);
    }

    public function testUnCodeEnMinusculesEstRameneAuxMajuscules(): void
    {
        self::assertSame('K7M2QX', CodeSalle::essayer('k7m2qx')?->valeur());
        self::assertSame('K7M2QX', CodeSalle::depuis('K7m2Qx')->valeur());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function codesInvalides(): iterable
    {
        yield 'vide' => [''];
        yield 'cinq caracteres' => ['K7M2Q'];
        yield 'sept caracteres' => ['K7M2QXA'];
        yield 'avec un I' => ['K7M2QI'];
        yield 'avec un L' => ['K7M2QL'];
        yield 'avec un O' => ['K7M2QO'];
        yield 'avec un zero' => ['K7M2Q0'];
        yield 'avec un un' => ['K7M2Q1'];
        yield 'avec un espace' => ['K7M2Q '];
        yield 'avec un retour a la ligne final' => ["K7M2QX\n"];
        yield 'avec un accent' => ['K7M2QÉ'];
        yield 'avec un tiret' => ['K7M-QX'];
    }

    #[DataProvider('codesInvalides')]
    public function testUnCodeMalFormeEstRefuseSansDifferenceAvecUnCodeInconnu(string $brut): void
    {
        self::assertNull(CodeSalle::essayer($brut));

        try {
            CodeSalle::depuis($brut);
            self::fail('SALLE_INTROUVABLE attendu.');
        } catch (SalleException $exception) {
            self::assertSame('SALLE_INTROUVABLE', $exception->codeErreur());
        }
    }
}
