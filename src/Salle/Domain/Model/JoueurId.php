<?php

declare(strict_types=1);

namespace App\Salle\Domain\Model;

/**
 * Le joueur vu depuis une salle : un uuid v7 (copie propre a `Salle`, jamais un import d'`Identite`). C'est le secret du
 * joueur (ADR 0007) : il ne sort jamais d'une reponse ni d'un journal.
 */
final readonly class JoueurId
{
    private const FORMAT = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

    private function __construct(private string $valeur)
    {
    }

    public static function depuis(string $valeur): self
    {
        if (1 !== preg_match(self::FORMAT, $valeur)) {
            throw new \InvalidArgumentException('Identifiant de joueur : uuid v7 attendu.');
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
