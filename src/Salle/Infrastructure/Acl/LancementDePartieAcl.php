<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Acl;

use App\Jeu\Application\Command\CreerPartie\CreerPartieCommand;
use App\Salle\Application\Port\LancementDePartie;
use App\Shared\Application\Bus\CommandBusInterface;

/** Anti-corruption vers `Jeu` : traduit le port de `Salle` en cas d'usage publie par `Jeu`, dans la transaction de la salle. */
final readonly class LancementDePartieAcl implements LancementDePartie
{
    public function __construct(private CommandBusInterface $commandes)
    {
    }

    public function lancer(string $partieId, string $jeu, array $membres): void
    {
        $this->commandes->dispatch(new CreerPartieCommand($partieId, $jeu, $membres));
    }
}
