<?php

declare(strict_types=1);

namespace App\Jeu\Application\Jeux\DessineDesMots;

use App\Jeu\Application\Port\EcouteurDEvenementsDeJeu;
use App\Jeu\Domain\Jeux\DessineDesMots\ChoixDeMots;
use App\Jeu\Domain\Jeux\DessineDesMots\DessineDesMotsRegles;
use App\Jeu\Domain\Jeux\DessineDesMots\Dictionnaire;
use App\Jeu\Domain\Model\EvenementDeJeu;

/**
 * Chaque mot qu'un dessinateur CHOISIT pese un peu plus lourd la fois suivante (ADR 0012 point 2). Le mot pris d'office
 * parce que personne n'a choisi (`automatique`) ne compte pas : ce n'est pas un choix.
 */
final readonly class CompterLeMotChoisi implements EcouteurDEvenementsDeJeu
{
    public function __construct(private Dictionnaire $dictionnaire, private ChoixDeMots $choix)
    {
    }

    public function surEvenement(string $jeu, EvenementDeJeu $evenement): void
    {
        $mot = $evenement->donnees['mot'] ?? null;
        if (DessineDesMotsRegles::IDENTIFIANT !== $jeu || 'mot.choisi' !== $evenement->type || false !== ($evenement->donnees['automatique'] ?? null) || !is_string($mot)) {
            return;
        }
        // Un mot qui ne vient pas du dictionnaire ne vient pas du tirage : on ne compte que ce qu'on connait.
        if ($this->dictionnaire->connait($mot)) {
            $this->choix->incrementer($mot);
        }
    }
}
