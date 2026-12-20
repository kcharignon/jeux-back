<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Jeux\DessineDesMots;

/**
 * Controle la liste des mots (ADR 0012, garde-fou lance par la CI) : le nombre attendu, la forme de chaque entree, un alphabet
 * strict (minuscules francaises accentuees, traits d'union entre deux parties, ni espace ni apostrophe ni chiffre), un poids
 * entier d'au moins 1, et AUCUN doublon une fois casse, accents et traits d'union ignores (`jet-ski` et `jetski` sont le meme mot).
 */
final class VerificateurDeMots
{
    private const MOT = '/^[a-zàâäçéèêëîïôöùûüÿœæ]+(?:-[a-zàâäçéèêëîïôöùûüÿœæ]+)*$/u';
    public const LONGUEUR_MIN = 2;
    public const LONGUEUR_MAX = 25;
    private const ERREURS_MAX = 20;

    /**
     * @param mixed $mots le contenu decode du fichier
     *
     * @return list<string> les problemes (les premiers seulement) ; vide : le fichier est bon
     */
    public static function verifier(mixed $mots, int $attendu): array
    {
        if (!is_array($mots) || !array_is_list($mots)) {
            return ['Le fichier doit etre un tableau JSON d\'objets {"mot", "poids"}.'];
        }

        $erreurs = [];
        $cles = [];
        foreach ($mots as $rang => $entree) {
            $lieu = sprintf('Entree %d', $rang + 1);
            if (!is_array($entree) || ['mot', 'poids'] !== array_keys($entree)) {
                $erreurs[] = $lieu.' : attendu un objet {"mot", "poids"}, dans cet ordre.';
                continue;
            }
            $mot = $entree['mot'];
            $poids = $entree['poids'];
            if (!is_string($mot) || 1 !== preg_match(self::MOT, $mot)) {
                $erreurs[] = sprintf('%s : mot invalide (%s) ; minuscules francaises et traits d\'union seulement.', $lieu, is_string($mot) ? '« '.$mot.' »' : 'pas un texte');
                continue;
            }
            $longueur = mb_strlen(str_replace('-', '', $mot));
            if ($longueur < self::LONGUEUR_MIN || $longueur > self::LONGUEUR_MAX) {
                $erreurs[] = sprintf('%s : « %s » a %d lettres (entre %d et %d attendues).', $lieu, $mot, $longueur, self::LONGUEUR_MIN, self::LONGUEUR_MAX);
            }
            if (!is_int($poids) || $poids < 1) {
                $erreurs[] = sprintf('%s : poids invalide pour « %s » (entier d\'au moins 1).', $lieu, $mot);
            }
            $cle = NormalisationDesMots::cle($mot);
            if (isset($cles[$cle])) {
                $erreurs[] = sprintf('%s : « %s » est le meme mot que « %s » (casse, accents et traits d\'union ignores).', $lieu, $mot, $cles[$cle]);
            }
            $cles[$cle] = $mot;
        }

        if (count($mots) !== $attendu) {
            array_unshift($erreurs, sprintf('%d mots au lieu de %d attendus.', count($mots), $attendu));
        }

        return array_slice($erreurs, 0, self::ERREURS_MAX);
    }
}
