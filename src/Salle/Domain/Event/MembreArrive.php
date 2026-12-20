<?php

declare(strict_types=1);

namespace App\Salle\Domain\Event;

use App\Salle\Domain\Model\MembreId;
use App\Salle\Domain\Model\Pseudo;

/** Un joueur entre dans la salle (le createur compris : c'est le premier evenement de la salle). */
final readonly class MembreArrive implements EvenementSalle
{
    public function __construct(private MembreId $membre, private Pseudo $pseudo, private bool $estHote)
    {
    }

    public function type(): string
    {
        return 'membre.arrive';
    }

    public function donnees(): array
    {
        return ['membre' => ['id' => $this->membre->valeur(), 'pseudo' => $this->pseudo->valeur(), 'estHote' => $this->estHote]];
    }
}
