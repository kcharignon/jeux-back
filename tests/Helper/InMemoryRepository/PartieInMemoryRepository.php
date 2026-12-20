<?php

declare(strict_types=1);

namespace App\Tests\Helper\InMemoryRepository;

use App\Jeu\Domain\Interface\PartieRepository;
use App\Jeu\Domain\Model\Action;
use App\Jeu\Domain\Model\EvenementDeJeu;
use App\Jeu\Domain\Model\Partie;
use App\Jeu\Domain\Model\PartieId;

/** Double fonctionnel : garde une COPIE a l'enregistrement et a la lecture (comme la base) et retient le journal ecrit. */
final class PartieInMemoryRepository implements PartieRepository
{
    /** @var array<string, Partie> */
    private array $parties = [];
    /** @var list<array{seq: int, action: Action}> */
    private array $actions = [];
    /** @var list<array{seq: int, evenement: EvenementDeJeu}> */
    private array $evenements = [];

    public function trouver(PartieId $id): ?Partie
    {
        $partie = $this->parties[$id->valeur()] ?? null;

        return null === $partie ? null : clone $partie;
    }

    public function enregistrer(Partie $partie): void
    {
        $this->actions = [...$this->actions, ...$partie->tirerActions()];
        $this->evenements = [...$this->evenements, ...$partie->tirerEvenements()];
        $this->parties[$partie->id()->valeur()] = clone $partie;
    }

    /** @return list<array{seq: int, action: Action}> */
    public function actionsEcrites(): array
    {
        return $this->actions;
    }

    /** @return list<array{seq: int, evenement: EvenementDeJeu}> */
    public function evenementsEcrits(): array
    {
        return $this->evenements;
    }
}
