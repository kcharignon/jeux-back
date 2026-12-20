<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\EmettreTicketRealtime;

use App\Shared\Application\Bus\CommandInterface;

/** Le joueur (deja authentifie) veut ouvrir une connexion temps reel. Rend un `TicketEmisDTO`. */
final readonly class EmettreTicketRealtimeCommand implements CommandInterface
{
    public function __construct(public string $joueurId)
    {
    }
}
