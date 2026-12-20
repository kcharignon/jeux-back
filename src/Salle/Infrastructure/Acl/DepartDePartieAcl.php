<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Acl;

use App\Jeu\Application\Command\QuitterPartie\QuitterPartieCommand;
use App\Salle\Application\Port\DepartDePartie;
use App\Shared\Application\Bus\CommandBusInterface;

/** Anti-corruption vers `Jeu` : traduit le port de `Salle` en cas d'usage publie par `Jeu`, dans la transaction de la salle. */
final readonly class DepartDePartieAcl implements DepartDePartie
{
    public function __construct(private CommandBusInterface $commandes)
    {
    }

    public function partir(string $partieId, string $membreId): void
    {
        $this->commandes->dispatch(new QuitterPartieCommand($partieId, $membreId));
    }
}
