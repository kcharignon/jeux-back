<?php

declare(strict_types=1);

namespace App\Salle\Application\Loader;

use App\Salle\Application\Query\LireSalle\SalleDTO;

/**
 * Port de lecture des salles. `estMoi` est calcule pour le joueur demande ; le DTO ne porte jamais d'identifiant de joueur.
 * Une salle expiree n'existe pas : null.
 */
interface SalleLoader
{
    /**
     * La salle de ce code (tel que saisi : le Loader le met en majuscules ; mal forme ou inconnu = null), qu'on en soit membre
     * ou non (le handler tranche : aucun `estMoi` = pas membre).
     */
    public function lireParCode(string $code, string $joueurId, \DateTimeImmutable $maintenant): ?SalleDTO;

    /** La salle ou se trouve le joueur, ou null. */
    public function lireCourante(string $joueurId, \DateTimeImmutable $maintenant): ?SalleDTO;
}
