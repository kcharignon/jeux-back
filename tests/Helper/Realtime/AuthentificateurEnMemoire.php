<?php

declare(strict_types=1);

namespace App\Tests\Helper\Realtime;

use App\Shared\Application\Realtime\Authentificateur;

/** Double de l'authentification du `hello` : les tickets connus rendent leur joueur, les autres sont refuses ; il note l'activite signalee. */
final class AuthentificateurEnMemoire implements Authentificateur
{
    /** @var array<string, string> */
    private array $tickets = [];
    /** @var list<string> */
    private array $activites = [];

    public function accepter(string $ticket, string $joueurId): void
    {
        $this->tickets[$ticket] = $joueurId;
    }

    public function authentifier(string $ticket): ?string
    {
        $joueurId = $this->tickets[$ticket] ?? null;
        if (null !== $joueurId) {
            $this->activites[] = $joueurId; // comme le vrai : s'authentifier est une activite
        }

        return $joueurId;
    }

    public function signalerActivite(string $joueurId): void
    {
        $this->activites[] = $joueurId;
    }

    /** @return list<string> */
    public function activites(): array
    {
        return $this->activites;
    }
}
