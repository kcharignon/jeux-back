<?php

declare(strict_types=1);

namespace App\Tests\Helper\InMemoryRepository;

use App\Identite\Domain\Interface\TicketRealtimeRepository;
use App\Identite\Domain\Model\JoueurId;
use App\Identite\Domain\Model\TicketRealtime;

/** Double fonctionnel : garde les tickets par empreinte, et un ticket consomme (ou expire) disparait, comme dans la base. */
final class TicketRealtimeInMemoryRepository implements TicketRealtimeRepository
{
    /** @var array<string, TicketRealtime> */
    private array $tickets = [];

    public function enregistrer(TicketRealtime $ticket): void
    {
        $this->tickets[$ticket->empreinte()] = $ticket;
    }

    public function consommer(string $empreinte, \DateTimeImmutable $maintenant): ?JoueurId
    {
        $ticket = $this->tickets[$empreinte] ?? null;
        unset($this->tickets[$empreinte]);

        return null === $ticket || $ticket->expireLe() <= $maintenant ? null : $ticket->joueurId();
    }

    public function nombre(): int
    {
        return count($this->tickets);
    }

    /** @return list<string> les empreintes gardees (jamais un secret) */
    public function empreintes(): array
    {
        return array_keys($this->tickets);
    }
}
