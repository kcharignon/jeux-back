<?php

declare(strict_types=1);

namespace App\Tests\Helper\InMemoryLoader;

use App\Jeu\Application\Loader\MembreDePartieLoader;

/** Double idiot : « joueur X, dans la partie P » vaut le membre programme, sinon personne. */
final class MembreDePartieInMemoryLoader implements MembreDePartieLoader
{
    /** @param array<string, string> $membres de `partie/joueur` vers l'identifiant public */
    public function __construct(private readonly array $membres = [])
    {
    }

    public function lire(string $partieId, string $joueurId): ?string
    {
        return $this->membres[$partieId.'/'.$joueurId] ?? null;
    }
}
