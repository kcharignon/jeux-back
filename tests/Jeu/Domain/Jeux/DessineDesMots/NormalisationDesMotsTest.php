<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Domain\Jeux\DessineDesMots;

use App\Jeu\Domain\Jeux\DessineDesMots\NormalisationDesMots;
use PHPUnit\Framework\TestCase;

final class NormalisationDesMotsTest extends TestCase
{
    public function testCasseAccentsTraitsDUnionEtEspacesSontIgnores(): void
    {
        self::assertSame('jetski', NormalisationDesMots::cle('jet-ski'));
        self::assertSame('jetski', NormalisationDesMots::cle('Jet Ski'));
        self::assertSame('jetski', NormalisationDesMots::cle('  JETSKI '));
        self::assertSame('arcenciel', NormalisationDesMots::cle('Arc-en-Ciel'));
        self::assertSame('eleve', NormalisationDesMots::cle('Élève'));
        self::assertSame('acote', NormalisationDesMots::cle('à-côté'));
    }

    public function testLigaturesEtTraitsDUnionTypographiques(): void
    {
        self::assertSame('coeur', NormalisationDesMots::cle('cœur'));
        self::assertSame('coeur', NormalisationDesMots::cle('COEUR'));
        self::assertSame('ae', NormalisationDesMots::cle('æ'));
        self::assertSame('jetski', NormalisationDesMots::cle("jet\u{2011}ski"));
    }

    public function testLePluriel_NEstPasAccepte(): void
    {
        self::assertNotSame(NormalisationDesMots::cle('chat'), NormalisationDesMots::cle('chats'));
    }
}
