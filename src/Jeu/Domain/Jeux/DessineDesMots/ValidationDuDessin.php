<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Jeux\DessineDesMots;

/**
 * Le serveur ne dessine jamais : il VALIDE les bornes d'une action de dessin, l'ordonne et la relaie (ADR 0012 point 4). Mêmes
 * champs et mêmes formes que le moteur du front (`docs/dessin.md`, `src/fonctionnalites/dessin/types.ts`) : grille de
 * 320 × 240 cases, 16 couleurs, 4 épaisseurs, trois formes. Une action avec un champ de plus ou de moins est refusée.
 */
final class ValidationDuDessin
{
    public const LARGEUR = 320;
    public const HAUTEUR = 240;
    public const COULEURS = 16;
    public const EPAISSEURS = 4;
    public const FORMES = ['carre', 'rond', 'triangle'];

    /** Bornes de la manche : points d'un trait entier, actions, points au total (le dessin est gardé en entier dans l'état). */
    public const POINTS_PAR_TRAIT = 500;
    public const POINTS_PAR_MORCEAU = 500;
    public const ACTIONS_PAR_MANCHE = 400;
    public const POINTS_PAR_MANCHE = 4_000;

    /**
     * @param array<string, mixed> $action
     *
     * @return bool vrai si l'action est une action de dessin bien formée, dans la grille (hors plafonds de la manche)
     */
    public static function estValide(array $action): bool
    {
        $cles = array_keys($action);
        sort($cles);

        return match ($action['op'] ?? null) {
            'annuler' => ['op'] === $cles,
            'remplir' => ['couleur', 'op', 'x', 'y'] === $cles && self::colonne($action['x']) && self::ligne($action['y']) && self::couleur($action['couleur']),
            'forme' => ['couleur', 'epaisseur', 'forme', 'op', 'plein', 'x0', 'x1', 'y0', 'y1'] === $cles
                && in_array($action['forme'], self::FORMES, true)
                && self::colonne($action['x0']) && self::ligne($action['y0']) && self::colonne($action['x1']) && self::ligne($action['y1'])
                && self::couleur($action['couleur']) && self::epaisseur($action['epaisseur']) && is_bool($action['plein']),
            'trait' => ['couleur', 'epaisseur', 'fin', 'id', 'op', 'points'] === $cles
                && self::identifiantDeTrait($action['id'])
                && self::couleur($action['couleur']) && self::epaisseur($action['epaisseur']) && is_bool($action['fin'])
                && self::points($action['points']),
            default => false,
        };
    }

    /** L'identifiant d'un trait : un entier, ou un texte non vide d'au plus 24 caractères (les morceaux d'un trait le partagent). */
    private static function identifiantDeTrait(mixed $id): bool
    {
        return (is_int($id) && $id >= 0) || (is_string($id) && '' !== $id && mb_strlen($id) <= 24);
    }

    private static function points(mixed $points): bool
    {
        if (!is_array($points) || !array_is_list($points) || [] === $points || count($points) > self::POINTS_PAR_MORCEAU) {
            return false;
        }
        foreach ($points as $point) {
            if (!is_array($point) || !array_is_list($point) || 2 !== count($point) || !self::colonne($point[0]) || !self::ligne($point[1])) {
                return false;
            }
        }

        return true;
    }

    private static function colonne(mixed $valeur): bool
    {
        return is_int($valeur) && $valeur >= 0 && $valeur < self::LARGEUR;
    }

    private static function ligne(mixed $valeur): bool
    {
        return is_int($valeur) && $valeur >= 0 && $valeur < self::HAUTEUR;
    }

    private static function couleur(mixed $valeur): bool
    {
        return is_int($valeur) && $valeur >= 0 && $valeur < self::COULEURS;
    }

    private static function epaisseur(mixed $valeur): bool
    {
        return is_int($valeur) && $valeur >= 0 && $valeur < self::EPAISSEURS;
    }
}
