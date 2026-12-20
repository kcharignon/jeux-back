<?php

declare(strict_types=1);

namespace App\Identite\Application\Query\LireJoueurCree;

/** Reponse de `POST /api/v1/joueurs` : la SEULE qui contient l'identifiant secret du joueur. */
final readonly class JoueurCreeDTO
{
    public function __construct(public string $id, public string $pseudo, public string $expireLe)
    {
    }
}
