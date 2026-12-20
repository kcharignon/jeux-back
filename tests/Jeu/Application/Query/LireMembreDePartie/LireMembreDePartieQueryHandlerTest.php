<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Application\Query\LireMembreDePartie;

use App\Jeu\Application\Query\LireMembreDePartie\LireMembreDePartieQuery;
use App\Jeu\Application\Query\LireMembreDePartie\LireMembreDePartieQueryHandler;
use App\Jeu\Domain\Exception\PartieException;
use App\Tests\Helper\InMemoryLoader\MembreDePartieInMemoryLoader;
use PHPUnit\Framework\TestCase;

final class LireMembreDePartieQueryHandlerTest extends TestCase
{
    public function testLeMembreEstCeluiDeLaSalleQuiJoueLaPartie(): void
    {
        $handler = new LireMembreDePartieQueryHandler(new MembreDePartieInMemoryLoader(['partie-9/joueur-1' => 'MEMBREAB']));

        self::assertSame('MEMBREAB', $handler(new LireMembreDePartieQuery('partie-9', 'joueur-1'))->membreId);
    }

    public function testUnJoueurQuiNEstPasDansLaSalleDeLaPartieNeLaVoitPas(): void
    {
        $handler = new LireMembreDePartieQueryHandler(new MembreDePartieInMemoryLoader(['partie-9/joueur-1' => 'MEMBREAB']));

        $this->expectExceptionObject(PartieException::introuvable());
        $handler(new LireMembreDePartieQuery('partie-9', 'joueur-2'));
    }
}
