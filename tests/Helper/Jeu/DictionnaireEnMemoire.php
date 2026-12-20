<?php

declare(strict_types=1);

namespace App\Tests\Helper\Jeu;

use App\Jeu\Domain\Jeux\DessineDesMots\Dictionnaire;

/** Dictionnaire d'un test : les poids de depart donnes, plus les choix qu'un test y ajoute. */
final class DictionnaireEnMemoire implements Dictionnaire
{
    /** @param array<string, int> $depart */
    public function __construct(private readonly array $depart, private readonly ChoixDeMotsEnMemoire $choix = new ChoixDeMotsEnMemoire())
    {
    }

    public function poids(): array
    {
        $poids = $this->depart;
        foreach ($this->choix->compteurs() as $mot => $nombre) {
            $poids[$mot] = ($poids[$mot] ?? 0) + $nombre;
        }

        return $poids;
    }

    public function poidsDeDepart(): array
    {
        return $this->depart;
    }

    public function connait(string $mot): bool
    {
        return isset($this->depart[$mot]);
    }
}
