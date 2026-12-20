<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Jeux;

use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Domain\Interface\CatalogueDesJeux;
use App\Jeu\Domain\Interface\ReglesDuJeu;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Le catalogue est la liste des `ReglesDuJeu` declarees au conteneur (etiquette `app.jeu.regles`, posee par `services.yaml`). */
final readonly class CatalogueDesJeuxInjecte implements CatalogueDesJeux
{
    /** @var array<string, ReglesDuJeu> */
    private array $jeux;

    /** @param iterable<ReglesDuJeu> $regles */
    public function __construct(#[AutowireIterator('app.jeu.regles')] iterable $regles)
    {
        $jeux = [];
        foreach ($regles as $jeu) {
            $jeux[$jeu->identifiant()] = $jeu;
        }
        $this->jeux = $jeux;
    }

    public function trouver(string $identifiant): ReglesDuJeu
    {
        return $this->jeux[$identifiant] ?? throw PartieException::jeuInconnu();
    }

    public function tous(): array
    {
        return array_values($this->jeux);
    }
}
