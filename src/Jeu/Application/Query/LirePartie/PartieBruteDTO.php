<?php

declare(strict_types=1);

namespace App\Jeu\Application\Query\LirePartie;

/** Ce que le loader lit : l'etat COMPLET et secret, qui ne sort jamais de l'Application (la requete le filtre en vue). */
final readonly class PartieBruteDTO
{
    /** @param array<string, mixed> $etat */
    public function __construct(
        public string $id,
        public string $jeu,
        public int $seq,
        public bool $terminee,
        public array $etat,
    ) {
    }
}
