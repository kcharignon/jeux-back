<?php

declare(strict_types=1);

namespace App\Salle\Domain\Model;

/** Identifiant interne d'une salle (uuid v7). Il ne sort jamais de l'API : le public connait le code. */
final readonly class SalleId
{
    private const FORMAT = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

    private function __construct(private string $valeur)
    {
    }

    public static function depuis(string $valeur): self
    {
        if (1 !== preg_match(self::FORMAT, $valeur)) {
            throw new \InvalidArgumentException('Identifiant de salle : uuid v7 attendu.');
        }

        return new self($valeur);
    }

    public function valeur(): string
    {
        return $this->valeur;
    }
}
