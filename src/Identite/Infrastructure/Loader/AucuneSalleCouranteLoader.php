<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Loader;

use App\Identite\Application\Loader\SalleCouranteLoader;
use App\Identite\Application\Query\LireMoi\SalleCouranteDTO;

/**
 * Tant que le contexte `Salle` n'existe pas (JB-005), aucun joueur n'est dans une salle. JB-006 remplace cette classe par
 * l'adaptateur `Infrastructure/Acl/` qui pose la requete publiee par `Salle`.
 */
final readonly class AucuneSalleCouranteLoader implements SalleCouranteLoader
{
    public function lire(string $joueurId): ?SalleCouranteDTO
    {
        return null;
    }
}
