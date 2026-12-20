<?php

declare(strict_types=1);

namespace App\Tests\Identite\Domain\Model;

use App\Identite\Domain\Model\JoueurId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class JoueurIdTest extends TestCase
{
    public function testUnUuidV7EstAccepte(): void
    {
        self::assertSame('018f0000-0000-7000-8000-000000000001', JoueurId::depuis('018f0000-0000-7000-8000-000000000001')->valeur());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function identifiantsInvalides(): iterable
    {
        yield 'vide' => [''];
        yield 'pas un uuid' => ['pas-un-uuid'];
        yield 'uuid v4' => ['018f0000-0000-4000-8000-000000000001'];
        yield 'majuscules' => ['018F0000-0000-7000-8000-000000000001'];
        yield 'variante inconnue' => ['018f0000-0000-7000-c000-000000000001'];
        yield 'trop court' => ['018f0000-0000-7000-8000-00000000001'];
        yield 'avec un suffixe' => ['018f0000-0000-7000-8000-000000000001 '];
        yield 'avec un retour a la ligne final' => ["018f0000-0000-7000-8000-000000000001\n"];
    }

    #[DataProvider('identifiantsInvalides')]
    public function testUnIdentifiantQuiNEstPasUnUuidV7EstRefuse(string $valeur): void
    {
        self::assertFalse(JoueurId::estValide($valeur));
        $this->expectException(\InvalidArgumentException::class);
        JoueurId::depuis($valeur);
    }
}
