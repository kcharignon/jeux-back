<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\ConsommerTicketRealtime;

use App\Identite\Domain\Exception\JoueurException;
use App\Identite\Domain\Interface\TicketRealtimeRepository;
use App\Identite\Domain\Model\TicketRealtime;
use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Usage unique : consommer supprime le ticket. C'est une ecriture qui rend une valeur (le joueur) : une lecture suivie d'une
 * suppression laisserait deux connexions passer avec le meme ticket.
 */
#[AsMessageHandler]
final readonly class ConsommerTicketRealtimeHandler
{
    public function __construct(private TicketRealtimeRepository $tickets, private Clock $horloge)
    {
    }

    /** @throws JoueurException `NON_AUTHENTIFIE` (ticket mal forme, inconnu, deja utilise ou expire : le serveur temps reel ferme alors la connexion) */
    public function __invoke(ConsommerTicketRealtimeCommand $commande): string
    {
        if (!TicketRealtime::aLaForme($commande->ticket)) {
            throw JoueurException::inconnu();
        }

        return ($this->tickets->consommer(TicketRealtime::empreinteDe($commande->ticket), $this->horloge->maintenant()) ?? throw JoueurException::inconnu())->valeur();
    }
}
