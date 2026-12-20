<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Acl;

use App\Identite\Application\Loader\SalleCouranteLoader;
use App\Identite\Application\Query\LireMoi\JoueurDansSalleDTO;
use App\Identite\Application\Query\LireMoi\PartieEnCoursDTO;
use App\Identite\Application\Query\LireMoi\SalleCouranteDTO;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Salle\Application\Query\LireSalleCourante\LireSalleCouranteQuery;
use App\Shared\Application\Bus\QueryBusInterface;

/**
 * Anti-corruption vers `Salle` : pose la requete publiee par `Salle` et traduit sa reponse dans les DTO d'`Identite`
 * (meme forme, classes distinctes : `Identite` n'importe rien de `Salle` hors de ce dossier).
 */
final readonly class SalleCouranteAcl implements SalleCouranteLoader
{
    public function __construct(private QueryBusInterface $requetes)
    {
    }

    public function lire(string $joueurId): ?SalleCouranteDTO
    {
        $salle = $this->requetes->ask(new LireSalleCouranteQuery($joueurId));
        if (!$salle instanceof SalleDTO) {
            return null;
        }

        return new SalleCouranteDTO(
            $salle->code,
            $salle->capacite,
            $salle->expireLe,
            $salle->seq,
            array_map(
                static fn (\App\Salle\Application\Query\LireSalle\JoueurDansSalleDTO $joueur): JoueurDansSalleDTO => new JoueurDansSalleDTO($joueur->id, $joueur->pseudo, $joueur->estHote, $joueur->estMoi),
                $salle->joueurs,
            ),
            null === $salle->partie ? null : new PartieEnCoursDTO($salle->partie->jeu, $salle->partie->id),
        );
    }
}
