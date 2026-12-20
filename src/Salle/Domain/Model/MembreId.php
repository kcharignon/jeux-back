<?php

declare(strict_types=1);

namespace App\Salle\Domain\Model;

use App\Shared\Domain\Interface\RandomSource;

/**
 * Identifiant PUBLIC d'un membre dans une salle (ADR 0011 point 5) : 8 caracteres de l'alphabet des codes de salle, tires
 * par `RandomSource` a l'arrivee, stables tant que le joueur reste dans la salle (un renommage le garde ; partir puis revenir
 * en donne un autre). Il relie l'API, les evenements et l'interface sans jamais devoiler l'uuid du joueur, qui reste un secret.
 */
final readonly class MembreId
{
    public const LONGUEUR = 8;
    private const FORMAT = '/^[ABCDEFGHJKMNPQRSTUVWXYZ2-9]{8}$/D';

    private function __construct(private string $valeur)
    {
    }

    public static function tirer(RandomSource $alea): self
    {
        $id = '';
        for ($i = 0; $i < self::LONGUEUR; ++$i) {
            $id .= CodeSalle::ALPHABET[$alea->entierEntre(0, strlen(CodeSalle::ALPHABET) - 1)];
        }

        return new self($id);
    }

    /** Reserve a l'infrastructure et aux builders de test. */
    public static function depuis(string $valeur): self
    {
        if (1 !== preg_match(self::FORMAT, $valeur)) {
            throw new \InvalidArgumentException('Identifiant de membre : 8 caracteres de l\'alphabet des codes attendus.');
        }

        return new self($valeur);
    }

    public function valeur(): string
    {
        return $this->valeur;
    }

    public function estLe(self $autre): bool
    {
        return $this->valeur === $autre->valeur;
    }
}
