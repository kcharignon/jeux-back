<?php

declare(strict_types=1);

namespace App\Salle\Domain\Model;

use App\Salle\Domain\Exception\SalleException;
use App\Shared\Domain\Service\NormalisationTexte;

/**
 * Le pseudo d'un membre DANS une salle (ADR 0007 points 3 et 7) : memes regles que celui d'un joueur (2 a 20 caracteres
 * NFC, sans caractere invisible), copiees ici parce qu'un contexte n'en importe pas un autre. Il est copie a l'arrivee et
 * suit le joueur quand il se renomme (`Salle::renommer`, JB-013) ; un retour apres coupure ne le change pas.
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
            throw SalleException::pseudoInvalide();
        }
        $texte = NormalisationTexte::nfc($brut);
        if (null === $texte || NormalisationTexte::contientCaractereInvisible($texte)) {
            throw SalleException::pseudoInvalide();
        }
        $texte = NormalisationTexte::reduireLesEspaces($texte);
        $longueur = mb_strlen($texte, 'UTF-8');
        if ($longueur < self::LONGUEUR_MIN || $longueur > self::LONGUEUR_MAX) {
            throw SalleException::pseudoInvalide();
        }

        return new self($texte);
    }

    public function valeur(): string
    {
        return $this->valeur;
    }

    /** Cle de comparaison : deux pseudos de meme cle sont « le meme » dans une salle. */
    public function cle(): string
    {
        return NormalisationTexte::cle($this->valeur);
    }
}
