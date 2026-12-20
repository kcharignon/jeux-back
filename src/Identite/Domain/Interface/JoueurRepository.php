<?php

declare(strict_types=1);

namespace App\Identite\Domain\Interface;

use App\Identite\Domain\Model\Joueur;
use App\Identite\Domain\Model\JoueurId;

/** Charger un joueur pour le modifier, l'enregistrer. Jamais pour l'afficher (c'est le role d'un Loader). */
interface JoueurRepository
{
    /** Le joueur s'il existe ET n'a pas expire a cet instant, sinon null. */
    public function trouverActif(JoueurId $id, \DateTimeImmutable $maintenant): ?Joueur;

    /** Cree le joueur ou met a jour son expiration. */
    public function enregistrer(Joueur $joueur): void;
}
