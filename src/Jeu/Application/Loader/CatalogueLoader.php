<?php

declare(strict_types=1);

namespace App\Jeu\Application\Loader;

use App\Jeu\Application\Query\ListerJeux\JeuDTO;

/** Lecture du catalogue pour affichage. */
interface CatalogueLoader
{
    /** @return list<JeuDTO> */
    public function lister(): array;
}
