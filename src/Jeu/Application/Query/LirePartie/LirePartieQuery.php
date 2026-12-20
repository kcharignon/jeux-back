<?php

declare(strict_types=1);

namespace App\Jeu\Application\Query\LirePartie;

use App\Shared\Application\Bus\QueryInterface;

/**
 * La partie vue par un membre (identifiant PUBLIC, jamais l'uuid du joueur) : sa vue privee (sauf `avecVue: false`) et, si
 * `depuisSeq` est donne, les evenements qu'il a le droit de voir apres ce numero. Une seule lecture : vue et evenements se suivent.
 */
final readonly class LirePartieQuery implements QueryInterface
{
    public function __construct(
        public string $partieId,
        public string $membreId,
        public ?int $depuisSeq = null,
        public bool $avecVue = true,
    ) {
    }
}
