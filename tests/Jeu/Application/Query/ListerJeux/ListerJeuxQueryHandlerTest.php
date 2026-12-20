<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Application\Query\ListerJeux;

use App\Jeu\Application\Query\ListerJeux\JeuDTO;
use App\Jeu\Application\Query\ListerJeux\ListerJeuxQuery;
use App\Jeu\Application\Query\ListerJeux\ListerJeuxQueryHandler;
use App\Tests\Helper\InMemoryLoader\CatalogueInMemoryLoader;
use PHPUnit\Framework\TestCase;

final class ListerJeuxQueryHandlerTest extends TestCase
{
    public function testRendLesJeuxDuCatalogueEtLeurNombre(): void
    {
        // Given un catalogue de deux jeux
        $loader = new CatalogueInMemoryLoader([new JeuDTO('a', 'A', 2, 4), new JeuDTO('b', 'B', 3, 8)]);

        // When on le demande
        $jeux = (new ListerJeuxQueryHandler($loader))(new ListerJeuxQuery());

        // Then les deux jeux, et leur nombre, en une seule lecture
        self::assertCount(2, $jeux->member);
        self::assertSame(2, $jeux->totalItems);
        self::assertSame(1, $loader->appels());
    }

    public function testUnCatalogueVideEstUneListeVide(): void
    {
        $jeux = (new ListerJeuxQueryHandler(new CatalogueInMemoryLoader()))(new ListerJeuxQuery());

        self::assertSame([], $jeux->member);
        self::assertSame(0, $jeux->totalItems);
    }
}
