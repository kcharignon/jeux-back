<?php

declare(strict_types=1);

namespace App\Identite\Domain\Interface;

use App\Identite\Domain\Model\JoueurId;
use App\Identite\Domain\Model\TicketRealtime;

interface TicketRealtimeRepository
{
    public function enregistrer(TicketRealtime $ticket): void;

    /**
     * Consomme le ticket de cette empreinte, ATOMIQUEMENT : deux connexions qui presentent le meme ticket au meme instant,
     * une seule reussit. Le joueur du ticket s'il existe et n'a pas expire (a `expireLe` pile, il est expire), sinon null.
     * Un ticket expire est supprime aussi : il ne sert plus.
     */
    public function consommer(string $empreinte, \DateTimeImmutable $maintenant): ?JoueurId;
}
