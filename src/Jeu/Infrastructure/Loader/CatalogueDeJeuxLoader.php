<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Loader;

use App\Jeu\Application\Loader\CatalogueLoader;
use App\Jeu\Application\Query\ListerJeux\JeuDTO;
use App\Jeu\Domain\Interface\CatalogueDesJeux;

/** Le catalogue vit dans le code (les regles), pas en base : rien a lire que les jeux declares. */
final readonly class CatalogueDeJeuxLoader implements CatalogueLoader
{
    public function __construct(private CatalogueDesJeux $catalogue)
    {
    }

    public function lister(): array
    {
        return array_map(
            static fn ($regles): JeuDTO => new JeuDTO($regles->identifiant(), $regles->nom(), $regles->joueursMin(), $regles->joueursMax()),
            $this->catalogue->tous(),
        );
    }
}
