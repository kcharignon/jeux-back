<?php

declare(strict_types=1);

namespace App\Identite\Domain\Model;

use App\Identite\Domain\Exception\JoueurException;
use App\Shared\Domain\Service\NormalisationTexte;

/**
 * Le nom qu'un joueur se donne (ADR 0007 point 7) : 2 a 20 caracteres apres normalisation Unicode NFC, espaces de debut
 * et de fin retires, espaces repetes reduits a un, sans caractere de controle ni de formatage. Toujours affiche comme du
 * texte, jamais comme du HTML (c'est au front de ne pas l'interpreter).
 */
final readonly class Pseudo
{
    public const LONGUEUR_MIN = 2;
    public const LONGUEUR_MAX = 20;

    private function __construct(private string $valeur)
    {
    }

    public static function depuis(?string $brut): self
    {
        if (null === $brut) {
            throw JoueurException::pseudoInvalide();
        }
        $texte = NormalisationTexte::nfc($brut);
        if (null === $texte || NormalisationTexte::contientCaractereInvisible($texte)) {
            throw JoueurException::pseudoInvalide();
        }
        $texte = NormalisationTexte::reduireLesEspaces($texte);
        $longueur = mb_strlen($texte, 'UTF-8');
        if ($longueur < self::LONGUEUR_MIN || $longueur > self::LONGUEUR_MAX) {
            throw JoueurException::pseudoInvalide();
        }

        return new self($texte);
    }

    public function valeur(): string
    {
        return $this->valeur;
    }

    /** Cle de comparaison : casse, accents et caracteres invisibles ignores. */
    public function cle(): string
    {
        return NormalisationTexte::cle($this->valeur);
    }
}
