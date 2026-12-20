<?php

declare(strict_types=1);

namespace App\Salle\Application\Query\LireSalleCourante;

use App\Shared\Application\Bus\QueryInterface;

/** Publiee pour `Identite` (adaptateur `Infrastructure/Acl/` d'`Identite`) : la salle du joueur, ou null. */
final readonly class LireSalleCouranteQuery implements QueryInterface
{
    public function __construct(public string $joueurId)
    {
    }
}
