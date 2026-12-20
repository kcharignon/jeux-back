<?php

declare(strict_types=1);

namespace App\Shared\Domain\Service;

/**
 * Briques techniques de texte partagees par les contextes qui acceptent un texte de joueur (un pseudo) : chaque contexte
 * garde SA regle (longueurs, vocabulaire), mais normalise et compare de la meme facon. Aucune notion metier ici.
 */
final class NormalisationTexte
{
    /** Forme Unicode NFC (un « e » suivi d'un accent devient « é »), ou null si le texte n'est pas de l'UTF-8 valide. */
    public static function nfc(string $texte): ?string
    {
        if (!mb_check_encoding($texte, 'UTF-8')) {
            return null;
        }
        $normalise = \Normalizer::normalize($texte, \Normalizer::FORM_C);

        return \is_string($normalise) ? $normalise : null;
    }

    /**
     * Vrai si le texte contient un caractere de controle (Cc : tabulation, retour a la ligne), de formatage (Cf :
     * zero-largeur, marques bidirectionnelles) ou un separateur de ligne ou de paragraphe (Zl, Zp) : invisibles ou
     * capables de casser l'affichage.
     */
    public static function contientCaractereInvisible(string $texte): bool
    {
        return 1 === preg_match('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u', $texte);
    }

    /** Retire les espaces de debut et de fin et reduit chaque suite d'espaces (Zs, dont l'insecable) a un espace simple. */
    public static function reduireLesEspaces(string $texte): string
    {
        return trim(preg_replace('/\p{Zs}+/u', ' ', $texte) ?? '', ' ');
    }

    /**
     * Cle de comparaison : deux textes qui se ressemblent a l'ecran (casse, accents, caracteres invisibles) donnent la
     * meme cle. `Léa`, `lea` et `LÉA` ont la meme cle.
     */
    public static function cle(string $texte): string
    {
        $decompose = \Normalizer::normalize($texte, \Normalizer::FORM_KD);
        $sansAccents = preg_replace('/[\p{Mn}\p{Cf}\p{Cc}]/u', '', \is_string($decompose) ? $decompose : $texte);

        return mb_convert_case($sansAccents ?? $texte, MB_CASE_FOLD, 'UTF-8');
    }
}
