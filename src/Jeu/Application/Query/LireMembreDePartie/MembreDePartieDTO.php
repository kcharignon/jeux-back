<?php

declare(strict_types=1);

namespace App\Jeu\Application\Query\LireMembreDePartie;

/** Son identifiant PUBLIC dans la salle qui joue la partie (joueur ou spectateur : la vue de la partie le dit). */
final readonly class MembreDePartieDTO
{
    public function __construct(public string $membreId)
    {
    }
}
