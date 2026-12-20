<?php

declare(strict_types=1);

namespace App\Salle\Domain\Event;

use App\Salle\Domain\Model\MembreId;

/** Un membre quitte la salle ; si c'etait l'hote, `nouvelHote` designe son successeur (sinon null). */
final readonly class MembreParti implements EvenementSalle
{
    public function __construct(private MembreId $membre, private ?MembreId $nouvelHote)
    {
    }

    public function type(): string
    {
        return 'membre.parti';
    }

    public function donnees(): array
    {
        return ['membreId' => $this->membre->valeur(), 'nouvelHoteId' => $this->nouvelHote?->valeur()];
    }
}
