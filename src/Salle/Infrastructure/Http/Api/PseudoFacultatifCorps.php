<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Http\Api;

use OpenApi\Attributes as OA;

/**
 * Corps facultatif de `creerSalle` et `rejoindreSalle` (schema `PseudoFacultatifCorps` du contrat, genere d'ici) : le pseudo
 * propre a la salle. Valide par le domaine (`Pseudo`) : refuse, il donne `422 PSEUDO_INVALIDE`.
 */
#[OA\Schema(schema: 'PseudoFacultatifCorps')]
final readonly class PseudoFacultatifCorps
{
    public function __construct(
        #[OA\Property(
            description: 'Pseudo propre a la salle, memes regles que `CreerJoueurCorps.pseudo`. Absent : le pseudo du joueur. Ignore si le joueur est deja membre de la salle.',
            type: 'string',
            example: 'Lea2',
            maxLength: 20,
            minLength: 2,
        )]
        public ?string $pseudo = null,
    ) {
    }
}
