<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Application\Bus\CommandInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

final class MessengerCommandBus extends BusMessenger implements CommandBusInterface
{
    public function __construct(#[Autowire(service: 'command.bus')] MessageBusInterface $bus)
    {
        parent::__construct($bus);
    }

    public function dispatch(CommandInterface $commande): mixed
    {
        return $this->executer($commande);
    }
}
