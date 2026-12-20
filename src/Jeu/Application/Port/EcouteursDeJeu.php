<?php

declare(strict_types=1);

namespace App\Jeu\Application\Port;

use App\Jeu\Domain\Model\EvenementDeJeu;

/** Tous les ecouteurs d'evenements de jeu, vus comme un seul (l'infrastructure les rassemble, comme le catalogue rassemble les regles). */
interface EcouteursDeJeu
{
    public function annoncer(string $jeu, EvenementDeJeu $evenement): void;
}
