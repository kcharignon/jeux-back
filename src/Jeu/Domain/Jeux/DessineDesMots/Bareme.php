<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Jeux\DessineDesMots;

/**
 * Le barème de « Dessine des mots » et les durées des phases, en UN seul endroit (ADR 0012 point 6) : on règle le jeu sans
 * toucher aux règles. Calcul entier, jamais de flottant (un score ne dépend pas de l'arrondi d'une machine).
 */
final class Bareme
{
    /** Durée de chaque phase, en millisecondes. */
    public const DUREE_CHOIX_MS = 15_000;
    public const DUREE_DESSIN_MS = 30_000;
    public const DUREE_REVELATION_MS = 6_000;

    /** Points d'un devineur qui trouve au dernier moment, et ce qu'il peut gagner de plus s'il trouve tout de suite. */
    private const POINTS_MINIMUM = 20;
    private const POINTS_DE_RAPIDITE = 80;

    /** Le dessinateur gagne la moitié (arrondie en bas) de la somme des points des devineurs. */
    private const DIVISEUR_DESSINATEUR = 2;

    /** @param int $ecouleMs temps passé depuis le début de la phase de dessin quand le devineur a trouvé */
    public static function pointsDuDevineur(int $ecouleMs): int
    {
        $ecoule = max(0, min($ecouleMs, self::DUREE_DESSIN_MS));

        return self::POINTS_MINIMUM + intdiv(self::POINTS_DE_RAPIDITE * (self::DUREE_DESSIN_MS - $ecoule), self::DUREE_DESSIN_MS);
    }

    /** @param list<int> $pointsDesDevineurs les points gagnés par chaque devineur qui a trouvé */
    public static function pointsDuDessinateur(array $pointsDesDevineurs): int
    {
        return intdiv(array_sum($pointsDesDevineurs), self::DIVISEUR_DESSINATEUR);
    }
}
