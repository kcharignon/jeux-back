<?php

declare(strict_types=1);

namespace App\Jeu\Application\Query\ListerJeux;

/** Schema `Jeu` du contrat. */
final readonly class JeuDTO
{
    public function __construct(public string $id, public string $nom, public int $joueursMin, public int $joueursMax)
    {
    }
}
