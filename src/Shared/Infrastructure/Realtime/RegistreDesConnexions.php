<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Realtime;

use App\Shared\Application\Realtime\Connexion;

/** Les connexions ouvertes du processus (un seul : ADR 0003). Sert au plafond par joueur et a l'annonce d'arret. */
final class RegistreDesConnexions
{
    /** @var array<int, Connexion> */
    private array $connexions = [];

    public function ajouter(Connexion $connexion): void
    {
        $this->connexions[$connexion->id()] = $connexion;
    }

    public function retirer(Connexion $connexion): void
    {
        unset($this->connexions[$connexion->id()]);
    }

    public function nombrePourJoueur(string $joueurId): int
    {
        return count(array_filter($this->connexions, static fn (Connexion $c): bool => $c->joueurId() === $joueurId));
    }

    /** @return list<Connexion> */
    public function toutes(): array
    {
        return array_values($this->connexions);
    }
}
