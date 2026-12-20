<?php

declare(strict_types=1);

namespace App\Tests\Helper\Jeu;

use App\Jeu\Domain\Jeux\DessineDesMots\ChoixDeMots;

/** Compteurs de choix en memoire. */
final class ChoixDeMotsEnMemoire implements ChoixDeMots
{
    /** @var array<string, int> */
    private array $compteurs = [];

    public function incrementer(string $mot): void
    {
        $this->compteurs[$mot] = ($this->compteurs[$mot] ?? 0) + 1;
    }

    public function solder(): int
    {
        $nombre = count($this->compteurs);
        $this->compteurs = [];

        return $nombre;
    }

    /** @return array<string, int> */
    public function compteurs(): array
    {
        return $this->compteurs;
    }
}
