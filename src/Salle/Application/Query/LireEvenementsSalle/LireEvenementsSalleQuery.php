<?php

declare(strict_types=1);

namespace App\Salle\Application\Query\LireEvenementsSalle;

use App\Shared\Application\Bus\QueryInterface;

/** Pour le temps reel (JB-007) : les evenements de la salle arrives apres `depuisSeq`, pour un membre de cette salle. */
final readonly class LireEvenementsSalleQuery implements QueryInterface
{
    public function __construct(public string $code, public string $joueurId, public int $depuisSeq)
    {
    }
}
