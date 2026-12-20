<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Http\Api\LancerPartie;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

/** Corps de `lancerPartie` (schema `LancerPartieCorps` du contrat, genere d'ici). */
#[OA\Schema(schema: 'LancerPartieCorps', required: ['jeu'])]
final readonly class LancerPartieCorps
{
    public function __construct(
        #[OA\Property(description: "Identifiant d'un jeu du catalogue (`listerJeux`).", type: 'string', example: 'dessine-des-mots', maxLength: 60)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 60)]
        public string $jeu = '',
    ) {
    }
}
