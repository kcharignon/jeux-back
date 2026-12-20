<?php

declare(strict_types=1);

namespace App\Jeu\Application\Query\LirePartie;

/** Un evenement du journal, deja filtre pour le membre qui le lit. `seq` est le numero de l'action qui l'a produit. */
final readonly class EvenementPartieDTO
{
    /** @param array<string, mixed> $donnees */
    public function __construct(public int $seq, public string $type, public array $donnees)
    {
    }
}
