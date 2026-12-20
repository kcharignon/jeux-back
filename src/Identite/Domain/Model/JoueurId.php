<?php

declare(strict_types=1);

namespace App\Identite\Domain\Model;

/** Identifiant d'un joueur : un uuid v7 en minuscules. C'est aussi son SECRET (ADR 0007) : ne jamais le journaliser. */
final readonly class JoueurId
{
    private const FORMAT = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

    private function __construct(private string $valeur)
    {
    }

    public static function estValide(string $valeur): bool
    {
        return 1 === preg_match(self::FORMAT, $valeur);
    }

    public static function depuis(string $valeur): self
    {
        if (!self::estValide($valeur)) {
            throw new \InvalidArgumentException('Identifiant de joueur : uuid v7 attendu.');
        }

        return new self($valeur);
    }

    public function valeur(): string
    {
        return $this->valeur;
    }
}
