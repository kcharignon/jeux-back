<?php

declare(strict_types=1);

namespace App\Tests\Helper\Event;

use PHPUnit\Framework\TestCase;

final class SpyEventDispatcherTest extends TestCase
{
    public function testGardeLesEvenementsDansLOrdre(): void
    {
        // Given un espion
        $espion = new SpyEventDispatcher();
        $premier = new \stdClass();
        $second = new \ArrayObject();

        // When on publie deux evenements
        $espion->dispatch($premier);
        $espion->dispatch($second);

        // Then il les rend dans l'ordre
        self::assertSame([$premier, $second], $espion->evenements());
    }
}
