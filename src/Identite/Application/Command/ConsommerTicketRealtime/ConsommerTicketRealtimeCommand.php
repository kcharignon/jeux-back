<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\ConsommerTicketRealtime;

use App\Shared\Application\Bus\CommandInterface;

/** Le serveur temps reel presente le ticket recu dans `hello`. Rend l'identifiant du joueur (`string`). Jamais appelee par un controller. */
final readonly class ConsommerTicketRealtimeCommand implements CommandInterface
{
    public function __construct(public string $ticket)
    {
    }
}
