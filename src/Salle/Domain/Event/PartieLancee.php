<?php

declare(strict_types=1);

namespace App\Salle\Domain\Event;

use App\Salle\Domain\Model\PartieEnCours;

/** L'hote lance une partie : les membres passent a l'ecran du jeu. L'identifiant de la partie n'est pas un secret (celui du joueur l'est). */
final readonly class PartieLancee implements EvenementSalle
{
    public function __construct(private PartieEnCours $partie)
    {
    }

    public function type(): string
    {
        return 'partie.lancee';
    }

    public function donnees(): array
    {
        return ['jeu' => $this->partie->jeu, 'partieId' => $this->partie->id];
    }
}
