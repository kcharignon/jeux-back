<?php

declare(strict_types=1);

namespace App\Salle\Application\Query\LireEvenementsSalle;

/** Un evenement du journal, tel qu'il a ete ecrit : public aux membres, jamais d'uuid de joueur. */
final readonly class EvenementSalleDTO
{
    /** @param array<string, mixed> $donnees */
    public function __construct(public int $seq, public string $type, public array $donnees, public string $creeLe)
    {
    }
}
