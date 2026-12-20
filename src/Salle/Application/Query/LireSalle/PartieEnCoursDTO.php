<?php

declare(strict_types=1);

namespace App\Salle\Application\Query\LireSalle;

/** Schema `PartieEnCours` du contrat : le jeu et l'identifiant de la partie que joue la salle. */
final readonly class PartieEnCoursDTO
{
    public function __construct(public string $jeu, public string $id)
    {
    }
}
