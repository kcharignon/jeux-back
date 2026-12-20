<?php

declare(strict_types=1);

namespace App\Shared\Application\Realtime;

/** Un travail de fond du processus temps reel (ecoute du journal, minuteries d'un jeu), lance au demarrage, arrete a l'arret. */
interface TacheServeur
{
    public function demarrer(): void;

    public function arreter(): void;
}
