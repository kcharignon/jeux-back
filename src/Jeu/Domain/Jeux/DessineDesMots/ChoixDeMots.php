<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Jeux\DessineDesMots;

/** Le journal des mots choisis par les dessinateurs : un compteur par mot, qui ne fait que monter. */
interface ChoixDeMots
{
    /** Ajoute 1 au poids du mot (le cree s'il n'a jamais ete choisi). */
    public function incrementer(string $mot): void;

    /** Remet tous les compteurs a zero (une fois le fichier exporte et deploye, les choix y sont comptes) ; rend le nombre de mots effaces. */
    public function solder(): int;
}
