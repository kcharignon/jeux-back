<?php

declare(strict_types=1);

namespace App\Jeu\Application\Port;

use App\Jeu\Domain\Model\EvenementDeJeu;

/**
 * Un effet de bord d'un jeu, declenche dans la transaction de l'action qui a produit l'evenement (compter un choix, par exemple).
 * Appele une seule fois par evenement : une action rejouee (meme `id`) n'en produit pas de nouveau.
 */
interface EcouteurDEvenementsDeJeu
{
    public function surEvenement(string $jeu, EvenementDeJeu $evenement): void;
}
