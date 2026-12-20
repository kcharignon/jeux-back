<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Acl;

use App\Jeu\Application\Loader\MembreDePartieLoader;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Salle\Application\Query\LireSalleCourante\LireSalleCouranteQuery;
use App\Shared\Application\Bus\QueryBusInterface;

/**
 * Anti-corruption vers `Salle` : un joueur est dans la partie quand la salle ou il est membre la joue. Pose la requete publiee
 * par `Salle` (`LireSalleCouranteQuery`) ; l'uuid du joueur ne va que vers elle, jamais dans la reponse.
 */
final readonly class MembreDePartieAcl implements MembreDePartieLoader
{
    public function __construct(private QueryBusInterface $requetes)
    {
    }

    public function lire(string $partieId, string $joueurId): ?string
    {
        $salle = $this->requetes->ask(new LireSalleCouranteQuery($joueurId));
        if (!$salle instanceof SalleDTO || $salle->partie?->id !== $partieId) {
            return null;
        }
        foreach ($salle->joueurs as $joueur) {
            if ($joueur->estMoi) {
                return $joueur->id;
            }
        }

        return null;
    }
}
