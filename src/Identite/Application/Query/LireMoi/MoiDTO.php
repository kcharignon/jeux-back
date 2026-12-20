<?php

declare(strict_types=1);

namespace App\Identite\Application\Query\LireMoi;

/** Reponse de `GET /api/v1/moi` : jamais l'identifiant ni l'expiration du joueur. */
final readonly class MoiDTO
{
    public function __construct(public string $pseudo, public ?SalleCouranteDTO $salleCourante)
    {
    }
}
