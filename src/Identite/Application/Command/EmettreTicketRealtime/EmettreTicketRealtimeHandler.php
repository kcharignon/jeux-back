<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\EmettreTicketRealtime;

use App\Identite\Domain\Interface\TicketRealtimeRepository;
use App\Identite\Domain\Model\JoueurId;
use App\Identite\Domain\Model\TicketRealtime;
use App\Shared\Domain\Interface\Clock;
use App\Shared\Domain\Interface\SecretGenerator;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Le secret ne se relit nulle part (seule son empreinte est gardee) : c'est une des rares commandes qui rend une valeur,
 * parce qu'une lecture ne pourrait plus la retrouver.
 */
#[AsMessageHandler]
final readonly class EmettreTicketRealtimeHandler
{
    public function __construct(private TicketRealtimeRepository $tickets, private SecretGenerator $secrets, private Clock $horloge)
    {
    }

    public function __invoke(EmettreTicketRealtimeCommand $commande): TicketEmisDTO
    {
        $secret = $this->secrets->generer();
        $this->tickets->enregistrer(TicketRealtime::emettre($secret, JoueurId::depuis($commande->joueurId), $this->horloge->maintenant()));

        return new TicketEmisDTO($secret, TicketRealtime::DUREE_EN_SECONDES);
    }
}
