<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Acl;

use App\Jeu\Application\Port\FinDePartie;
use App\Salle\Application\Command\TerminerPartie\TerminerPartieCommand;
use App\Shared\Application\Bus\CommandBusInterface;

/** Anti-corruption vers `Salle` : la salle qui portait la partie la rend (dans la transaction de l'action qui l'a terminee). */
final readonly class FinDePartieAcl implements FinDePartie
{
    public function __construct(private CommandBusInterface $commandes)
    {
    }

    public function terminer(string $partieId): void
    {
        $this->commandes->dispatch(new TerminerPartieCommand($partieId));
    }
}
