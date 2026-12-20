<?php

declare(strict_types=1);

namespace App\Tests\Helper\Jeu;

use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Domain\Interface\CatalogueDesJeux;
use App\Jeu\Domain\Interface\ReglesDuJeu;

/** Catalogue fixe d'un test : les regles qu'on lui donne, rien d'autre. */
final readonly class CatalogueDesJeuxFixe implements CatalogueDesJeux
{
    /** @var list<ReglesDuJeu> */
    private array $jeux;

    public function __construct(ReglesDuJeu ...$jeux)
    {
        $this->jeux = array_values($jeux);
    }

    public function trouver(string $identifiant): ReglesDuJeu
    {
        foreach ($this->jeux as $jeu) {
            if ($jeu->identifiant() === $identifiant) {
                return $jeu;
            }
        }

        throw PartieException::jeuInconnu();
    }

    public function tous(): array
    {
        return $this->jeux;
    }
}
