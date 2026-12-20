<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Jeux\DessineDesMots;

/**
 * Les mots que le jeu peut proposer, avec leur poids EFFECTIF (poids du fichier + nombre de fois ou un dessinateur l'a
 * choisi, ADR 0012 point 2). Le poids ne baisse jamais : un mot choisi souvent est propose de plus en plus souvent.
 */
interface Dictionnaire
{
    /** @return array<string, int> mot (`jet-ski`) => poids effectif (au moins 1) */
    public function poids(): array;

    /** @return array<string, int> mot => poids du fichier seul (sans les choix) : ce que `app:mots:exporter` reecrit, augmente des choix */
    public function poidsDeDepart(): array;

    public function connait(string $mot): bool;
}
