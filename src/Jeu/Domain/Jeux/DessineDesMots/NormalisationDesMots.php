<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Jeux\DessineDesMots;

use App\Shared\Domain\Service\NormalisationTexte;

/**
 * Comparer des mots (docs/jeux/dessine-des-mots.md, « Deviner ») : sans casse, sans accents, sans traits d'union ni espaces ;
 * `œ` vaut `oe` et `æ` vaut `ae`. `Jet Ski`, `jetski` et `jet-ski` ont la meme cle ; le pluriel n'est pas accepte.
 */
final class NormalisationDesMots
{
    public static function cle(string $texte): string
    {
        $cle = NormalisationTexte::cle(str_replace(['œ', 'Œ', 'æ', 'Æ'], ['oe', 'oe', 'ae', 'ae'], $texte));

        return preg_replace('/[\s\-\x{2010}-\x{2015}]+/u', '', $cle) ?? $cle;
    }
}
