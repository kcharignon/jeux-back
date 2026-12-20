<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Http\Api\CreerJoueur;

use OpenApi\Attributes as OA;

/**
 * Corps de `POST /api/v1/joueurs` (schema `CreerJoueurCorps` du contrat, genere d'ici). Le pseudo est valide par le domaine
 * (`Pseudo`) : un pseudo invalide donne `422 PSEUDO_INVALIDE` ; un corps qui n'est pas du JSON de la bonne forme, ou sans
 * `pseudo`, donne `400 REQUETE_INVALIDE`.
 */
#[OA\Schema(schema: 'CreerJoueurCorps', required: ['pseudo'])]
final readonly class CreerJoueurCorps
{
    public function __construct(
        #[OA\Property(
            description: '2 a 20 caracteres apres normalisation (Unicode NFC, espaces de debut et de fin retires, espaces repetes reduits a un), sans caractere de controle (categorie Cc) ni de formatage (categorie Cf : zero-largeur, marques bidirectionnelles). Toujours affiche comme du texte, jamais comme du HTML.',
            type: 'string',
            example: 'Lea',
            maxLength: 20,
            minLength: 2,
        )]
        public string $pseudo,
    ) {
    }
}
