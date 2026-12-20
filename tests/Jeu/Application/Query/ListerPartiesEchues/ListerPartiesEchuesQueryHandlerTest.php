<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Application\Query\ListerPartiesEchues;

use App\Jeu\Application\Query\ListerPartiesEchues\ListerPartiesEchuesQuery;
use App\Jeu\Application\Query\ListerPartiesEchues\ListerPartiesEchuesQueryHandler;
use App\Jeu\Application\Query\ListerPartiesEchues\PartieEchueDTO;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryLoader\PartieInMemoryLoader;
use PHPUnit\Framework\TestCase;

final class ListerPartiesEchuesQueryHandlerTest extends TestCase
{
    public function testLesPartiesEchuesSontCellesQueLeLoaderRendPourLInstantDeLHorloge(): void
    {
        // Given deux parties echues et une horloge figee
        $echues = [new PartieEchueDTO('partie-1', 4), new PartieEchueDTO('partie-2', 7)];
        $loader = new PartieInMemoryLoader(null, [], $echues);
        $handler = new ListerPartiesEchuesQueryHandler($loader, new FrozenClock('2026-12-20T12:00:30+00:00'));

        // When on les liste (au plus une)
        $dto = $handler(new ListerPartiesEchuesQuery(1));

        // Then la limite est transmise, avec l'instant de l'horloge
        self::assertEquals([new PartieEchueDTO('partie-1', 4)], $dto->parties);
        self::assertSame('2026-12-20T12:00:30+00:00', $loader->echuesA()?->format(\DATE_ATOM));
    }
}
