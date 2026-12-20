<?php

declare(strict_types=1);

namespace App\Tests\Identite\Domain\Model;

use App\Identite\Domain\Exception\JoueurException;
use App\Identite\Domain\Model\Pseudo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PseudoTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, string}> saisie, pseudo attendu
     */
    public static function pseudosValides(): iterable
    {
        yield 'ordinaire' => ['Lea', 'Lea'];
        yield 'avec accent' => ['Léa', 'Léa'];
        yield 'deux caracteres (le minimum)' => ['Jo', 'Jo'];
        yield 'vingt caracteres (le maximum)' => [str_repeat('a', 20), str_repeat('a', 20)];
        yield 'vingt caracteres accentues' => [str_repeat('é', 20), str_repeat('é', 20)];
        yield 'bords retires' => ["  Lea \u{00A0}", 'Lea'];
        yield 'espaces repetes reduits' => ["Lea    Marie\u{2003}Dupont", 'Lea Marie Dupont'];
        yield 'accent decompose recompose (NFC)' => ["Le\u{0301}a", "L\u{00E9}a"];
        yield 'emoji' => ['Jo 🎲', 'Jo 🎲'];
        yield 'code HTML : du texte, jamais interprete' => ['<b>x</b>', '<b>x</b>'];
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
        yield 'que des espaces' => ['     '];
        yield 'un seul caractere' => ['a'];
        yield 'un seul caractere entoure d\'espaces' => ['  a  '];
        yield 'vingt et un caracteres' => [str_repeat('a', 21)];
        yield 'tabulation' => ["Lea\tB"];
        yield 'retour a la ligne' => ["Lea\nB"];
        yield 'zero-largeur' => ["Le\u{200B}a"];
        yield 'marque bidirectionnelle' => ["Lea\u{202E}"];
        yield 'octets qui ne sont pas de l\'UTF-8' => ["\xC3\x28ab"];
    }

    #[DataProvider('pseudosInvalides')]
    public function testUnPseudoInvalideEstRefuseAvecSonCode(?string $saisie): void
    {
        try {
            Pseudo::depuis($saisie);
            self::fail('Le pseudo aurait du etre refuse.');
        } catch (JoueurException $exception) {
            self::assertSame('PSEUDO_INVALIDE', $exception->codeErreur());
        }
    }

    public function testLaCleIgnoreCasseEtAccents(): void
    {
        // Given trois ecritures du meme prenom
        $a = Pseudo::depuis('Léa');
        $b = Pseudo::depuis('lea');
        $c = Pseudo::depuis('LÉA');

        // Then elles ont la meme cle de comparaison, un autre prenom non
        self::assertSame($a->cle(), $b->cle());
        self::assertSame($a->cle(), $c->cle());
        self::assertNotSame($a->cle(), Pseudo::depuis('Léa2')->cle());
    }
}
