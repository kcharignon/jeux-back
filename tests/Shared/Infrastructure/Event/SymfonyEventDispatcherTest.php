<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Event;

use App\Shared\Infrastructure\Event\SymfonyEventDispatcher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class SymfonyEventDispatcherTest extends TestCase
{
    public function testTransmetLEvenementAuxEcouteurs(): void
    {
        // Given un ecouteur de Symfony branche sur un evenement
        $symfony = new EventDispatcher();
        $recus = [];
        $symfony->addListener(\stdClass::class, static function (object $evenement) use (&$recus): void {
            $recus[] = $evenement;
        });
        $evenement = new \stdClass();

        // When on publie par le port du projet
        (new SymfonyEventDispatcher($symfony))->dispatch($evenement);

        // Then l'ecouteur l'a recu
        self::assertSame([$evenement], $recus);
    }
}
