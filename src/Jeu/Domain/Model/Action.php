<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Model;

/**
 * Ce qu'un joueur (ou le serveur) demande a une partie. `id` est une cle d'idempotence : le meme `id` rejoue n'a pas
 * d'effet de plus. `joueur` est l'identifiant public de membre ; il vaut null pour une action SYSTEME (`temps_ecoule`),
 * que le serveur seul peut emettre.
 */
final readonly class Action
{
    /** @param array<string, mixed> $donnees JSON-compatible */
    public function __construct(
        public string $id,
        public string $type,
        public ?string $joueur,
        public array $donnees = [],
    ) {
    }

    /** @param array<string, mixed> $donnees */
    public static function systeme(string $id, string $type, array $donnees = []): self
    {
        return new self($id, $type, null, $donnees);
    }

    public function estSysteme(): bool
    {
        return null === $this->joueur;
    }
}
