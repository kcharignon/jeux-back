<?php

declare(strict_types=1);

namespace App\Tests\Shared\Domain\Service;

use App\Shared\Domain\Service\NormalisationTexte;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NormalisationTexteTest extends TestCase
{
    public function testLeNfcRecomposeLesAccentsEtRefuseLUtf8Invalide(): void
    {
        // Given « e » suivi d'un accent combinant, et une suite d'octets qui n'est pas de l'UTF-8
        $decompose = "e\u{0301}";

        // Then le NFC donne le « é » d'un seul caractere ; l'UTF-8 invalide est refuse (null)
        self::assertSame("\u{00E9}", NormalisationTexte::nfc($decompose));
        self::assertNull(NormalisationTexte::nfc("\xC3\x28"));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function textes(): iterable
    {
        yield 'texte ordinaire' => ['Léa', false];
        yield 'emoji' => ['Léa 🎲', false];
        yield 'tabulation (Cc)' => ["Lea\tB", true];
        yield 'retour a la ligne (Cc)' => ["Lea\nB", true];
        yield 'caractere nul (Cc)' => ["Lea\0", true];
        yield 'zero-largeur (Cf)' => ["Le\u{200B}a", true];
        yield 'marque bidirectionnelle (Cf)' => ["Lea\u{202E}", true];
        yield 'separateur de ligne (Zl)' => ["Lea\u{2028}B", true];
        yield 'separateur de paragraphe (Zp)' => ["Lea\u{2029}B", true];
        yield 'espace insecable ordinaire (Zs)' => ["Lea\u{00A0}B", false];
    }

    #[DataProvider('textes')]
    public function testDetecteLesCaracteresInvisiblesOuDeControle(string $texte, bool $attendu): void
    {
        self::assertSame($attendu, NormalisationTexte::contientCaractereInvisible($texte));
    }

    public function testLesEspacesSontReduitsEtLesBordsRetires(): void
    {
        // Given des espaces de toutes sortes autour et entre les mots
        $texte = "  Lea \u{00A0}\u{2003} Marie  ";

        // Then les bords sont retires et chaque suite devient un espace simple
        self::assertSame('Lea Marie', NormalisationTexte::reduireLesEspaces($texte));
    }

    public function testLaCleIgnoreCasseAccentsEtCaracteresInvisibles(): void
    {
        // Then des pseudos qui se ressemblent a l'ecran ont la meme cle
        $cle = NormalisationTexte::cle('Léa');
        self::assertSame('lea', $cle);
        self::assertSame($cle, NormalisationTexte::cle('LEA'));
        self::assertSame($cle, NormalisationTexte::cle("Le\u{0301}a"));
        self::assertSame($cle, NormalisationTexte::cle("L\u{200B}éa"));
        // ... mais pas des pseudos differents
        self::assertNotSame($cle, NormalisationTexte::cle('Léa2'));
        self::assertNotSame($cle, NormalisationTexte::cle('Lea B'));
    }
}
