<?php

declare(strict_types=1);

namespace App\Jeu\Application\Query\ListerPartiesEchues;

use App\Shared\Application\Bus\QueryInterface;

/** Les parties dont l'echeance est passee : le serveur temps reel y emet `temps_ecoule`. */
final readonly class ListerPartiesEchuesQuery implements QueryInterface
{
    public function __construct(public int $limite = 50)
    {
    }
}
