<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\EmettreTicketRealtime;

/** Schema `TicketRealtime` du contrat. `ticket` n'existe que dans cette reponse : le serveur n'en garde que l'empreinte. */
final readonly class TicketEmisDTO
{
    public function __construct(public string $ticket, public int $expireDans)
    {
    }
}
