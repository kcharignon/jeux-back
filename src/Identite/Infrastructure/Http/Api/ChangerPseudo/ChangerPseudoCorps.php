<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Http\Api\ChangerPseudo;

use OpenApi\Attributes as OA;

/**
 * Corps de `PUT /api/v1/moi/pseudo` (schema `ChangerPseudoCorps` du contrat, genere d'ici). Le pseudo est valide par le
 * domaine (`Pseudo`) : refuse, il donne `422 PSEUDO_INVALIDE` ; un corps sans `pseudo` ou mal forme, `400 REQUETE_INVALIDE`.
 */
#[OA\Schema(schema: 'ChangerPseudoCorps', required: ['pseudo'])]
final readonly class ChangerPseudoCorps
{
    public function __construct(
        #[OA\Property(
            description: 'Nouveau pseudo, memes regles que `CreerJoueurCorps.pseudo`. Il remplace le pseudo du joueur ET celui qu\'il porte dans sa salle.',
            type: 'string',
            example: 'Lea la boss',
            maxLength: 20,
            minLength: 2,
        )]
        public string $pseudo,
    ) {
    }
}
