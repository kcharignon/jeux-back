<?php

declare(strict_types=1);

namespace App\Identite\Application\Query\LireMoi;

/** La partie que joue la salle du joueur, meme forme que `PartieEnCours` du contrat (copie propre a `Identite`). */
final readonly class PartieEnCoursDTO
{
    public function __construct(public string $jeu, public string $id)
    {
    }
}
