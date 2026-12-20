<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Model;

/** Identifiant d'une partie (uuid v7), engendre par l'appelant (la salle le garde) : le journal et les messages le citent. */
final readonly class PartieId
{
    private const FORMAT = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

    private function __construct(private string $valeur)
    {
    }

    public static function depuis(string $valeur): self
    {
        if (1 !== preg_match(self::FORMAT, $valeur)) {
            throw new \InvalidArgumentException('Identifiant de partie : uuid v7 attendu.');
        }

        return new self($valeur);
    }

    public function valeur(): string
    {
        return $this->valeur;
    }
}
