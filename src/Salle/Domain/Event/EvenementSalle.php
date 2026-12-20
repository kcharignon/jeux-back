<?php

declare(strict_types=1);

namespace App\Salle\Domain\Event;

/**
 * Un changement de salle visible des autres membres (ADR 0011). `type()` et `donnees()` sont ce qui est ecrit au journal
 * puis diffuse tel quel : publics aux membres, donc jamais d'uuid de joueur, seulement l'identifiant public de membre et le pseudo.
 */
interface EvenementSalle
{
    /** Nom stable de l'evenement, en minuscules separees par un point (`membre.arrive`). */
    public function type(): string;

    /** @return array<string, mixed> JSON-compatible */
    public function donnees(): array;
}
