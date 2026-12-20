<?php

declare(strict_types=1);

namespace App\Jeu\Application\Command\CreerPartie;

use App\Shared\Application\Bus\CommandInterface;

/** Publiee pour les autres contextes (la salle la lance par son anti-corruption) : l'appelant choisit l'identifiant et le garde. */
final readonly class CreerPartieCommand implements CommandInterface
{
    /** @param list<string> $joueurs identifiants publics de membre, dans l'ordre d'arrivee */
    public function __construct(public string $partieId, public string $jeu, public array $joueurs)
    {
    }
}
