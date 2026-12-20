<?php

declare(strict_types=1);

namespace App\Tests\Helper\InMemoryLoader;

use App\Identite\Application\Loader\SalleCouranteLoader;
use App\Identite\Application\Query\LireMoi\SalleCouranteDTO;

/** Double idiot du port de lecture vers `Salle` : rend la salle programmee, note les joueurs demandes. */
final class SalleCouranteInMemoryLoader implements SalleCouranteLoader
{
    private ?SalleCouranteDTO $reponse = null;
    /** @var list<string> */
    private array $appels = [];

    public function programmer(?SalleCouranteDTO $reponse): void
    {
        $this->reponse = $reponse;
    }

    public function lire(string $joueurId): ?SalleCouranteDTO
    {
        $this->appels[] = $joueurId;

        return $this->reponse;
    }

    /** @return list<string> */
    public function appels(): array
    {
        return $this->appels;
    }
}
