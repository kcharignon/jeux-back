<?php

declare(strict_types=1);

namespace App\Identite\Application\Loader;

use App\Identite\Application\Query\LireMoi\SalleCouranteDTO;

/**
 * Port de lecture vers le contexte `Salle` : la salle ou se trouve un joueur, complete, ou null. Adapte dans
 * `Infrastructure/Acl/` (JB-006) ; `Identite` n'importe jamais `Salle`.
 */
interface SalleCouranteLoader
{
    public function lire(string $joueurId): ?SalleCouranteDTO;
}
