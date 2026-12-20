<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Event;

use App\Shared\Domain\Interface\EventDispatcher;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final readonly class SymfonyEventDispatcher implements EventDispatcher
{
    public function __construct(private EventDispatcherInterface $dispatcher)
    {
    }

    public function dispatch(object $evenement): void
    {
        $this->dispatcher->dispatch($evenement);
    }
}
