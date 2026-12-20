<?php

declare(strict_types=1);

namespace App\Salle\Domain\Event;

use App\Salle\Domain\Model\MembreId;
use App\Salle\Domain\Model\Pseudo;

/** Un membre change de pseudo (JB-013) : il garde sa place, son rang et son identifiant public. */
final readonly class MembreRenomme implements EvenementSalle
{
    public function __construct(private MembreId $membre, private Pseudo $pseudo)
    {
    }

    public function type(): string
    {
        return 'membre.renomme';
    }

    public function donnees(): array
    {
        return ['membreId' => $this->membre->valeur(), 'pseudo' => $this->pseudo->valeur()];
    }
}
