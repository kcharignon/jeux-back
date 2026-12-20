<?php

declare(strict_types=1);

namespace App\Salle\Domain\Model;

/** La partie que la salle est en train de jouer : l'identifiant du jeu (`dessine-des-mots`) et celui de la partie, que le contexte `Jeu` garde. */
final readonly class PartieEnCours
{
    public function __construct(public string $jeu, public string $id)
    {
    }
}
