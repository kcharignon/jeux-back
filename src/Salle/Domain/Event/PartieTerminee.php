<?php

declare(strict_types=1);

namespace App\Salle\Domain\Event;

/** La partie est finie : la salle est libre d'en lancer une autre. L'identifiant n'est pas un secret. */
final readonly class PartieTerminee implements EvenementSalle
{
    public function __construct(private string $partieId)
    {
    }

    public function type(): string
    {
        return 'partie.terminee';
    }

    public function donnees(): array
    {
        return ['partieId' => $this->partieId];
    }
}
