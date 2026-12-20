<?php

declare(strict_types=1);

namespace App\Jeu\Application\Loader;

/** Qui est ce joueur dans la salle qui joue cette partie ? Repond `Salle` (adaptateur `Infrastructure/Acl/`). */
interface MembreDePartieLoader
{
    /** L'identifiant PUBLIC du membre de la salle de la partie, ou null si ce joueur n'est pas dans la salle qui la joue. */
    public function lire(string $partieId, string $joueurId): ?string;
}
