<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Application\Bus\QueryBusInterface;
use App\Shared\Application\Bus\QueryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

final class MessengerQueryBus extends BusMessenger implements QueryBusInterface
{
    public function __construct(#[Autowire(service: 'query.bus')] MessageBusInterface $bus)
    {
        parent::__construct($bus);
    }

    public function ask(QueryInterface $requete): mixed
    {
        return $this->executer($requete);
    }
}
