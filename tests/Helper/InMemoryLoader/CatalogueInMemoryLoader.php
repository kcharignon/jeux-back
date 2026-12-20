<?php

declare(strict_types=1);

namespace App\Tests\Helper\InMemoryLoader;

use App\Jeu\Application\Loader\CatalogueLoader;
use App\Jeu\Application\Query\ListerJeux\JeuDTO;

/** Double idiot : rend les jeux programmes et compte ses appels. */
final class CatalogueInMemoryLoader implements CatalogueLoader
{
    private int $appels = 0;

    /** @param list<JeuDTO> $jeux */
    public function __construct(private readonly array $jeux = [])
    {
    }

    public function lister(): array
    {
        ++$this->appels;

        return $this->jeux;
    }

    public function appels(): int
    {
        return $this->appels;
    }
}
