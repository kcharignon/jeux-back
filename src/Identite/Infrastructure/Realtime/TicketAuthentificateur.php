<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Realtime;

use App\Identite\Application\Command\ConsommerTicketRealtime\ConsommerTicketRealtimeCommand;
use App\Identite\Application\Command\ProlongerJoueur\ProlongerJoueurCommand;
use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Application\Realtime\Authentificateur;
use App\Shared\Domain\Exception\ExceptionMetier;

/**
 * Le ticket du `hello` devient un joueur : on consomme le ticket (usage unique), puis la connexion compte comme une activite
 * du joueur (ADR 0007 point 4) : sa vie est repoussee comme a chaque requete REST.
 */
final readonly class TicketAuthentificateur implements Authentificateur
{
    public function __construct(private CommandBusInterface $commandes)
    {
    }

    public function authentifier(string $ticket): ?string
    {
        try {
            $joueur = $this->commandes->dispatch(new ConsommerTicketRealtimeCommand($ticket));
        } catch (ExceptionMetier) {
            return null;
        }
        if (!is_string($joueur)) {
            return null;
        }
        $this->signalerActivite($joueur);

        return $joueur;
    }

    public function signalerActivite(string $joueurId): void
    {
        $this->commandes->dispatch(new ProlongerJoueurCommand($joueurId));
    }
}
