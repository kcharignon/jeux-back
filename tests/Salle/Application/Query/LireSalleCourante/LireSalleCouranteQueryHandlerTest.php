<?php

declare(strict_types=1);

namespace App\Tests\Salle\Application\Query\LireSalleCourante;

use App\Salle\Application\Query\LireSalle\JoueurDansSalleDTO;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Salle\Application\Query\LireSalleCourante\LireSalleCouranteQuery;
use App\Salle\Application\Query\LireSalleCourante\LireSalleCouranteQueryHandler;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryLoader\SalleInMemoryLoader;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class LireSalleCouranteQueryHandlerTest extends TestCase
{
    public function testRendLaSalleDuJoueurOuNullSansEnInventer(): void
    {
        // Given un loader qui connait une salle puis plus rien
        $joueur = ControlledUuidGenerator::identifiant(1);
        $salle = new SalleDTO('K7M2QX', 8, '2026-12-20T20:00:00+00:00', 3, [new JoueurDansSalleDTO('MEMBREAB', 'Lea', true, true)]);
        $loader = new SalleInMemoryLoader();
        $horloge = new FrozenClock();
        $handler = new LireSalleCouranteQueryHandler($loader, $horloge);

        // When on lit la salle courante dans les deux cas
        $loader->programmerCourante($salle);
        $avec = $handler(new LireSalleCouranteQuery($joueur));
        $loader->programmerCourante(null);
        $sans = $handler(new LireSalleCouranteQuery($joueur));

        // Then la salle, puis null ; le loader recoit le joueur et l'instant present
        self::assertSame($salle, $avec);
        self::assertNull($sans);
        self::assertEquals([[$joueur, $horloge->maintenant()], [$joueur, $horloge->maintenant()]], $loader->appelsCourante());
    }
}
