<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Acl;

use App\Identite\Application\Port\PseudoDansSalle;
use App\Salle\Application\Command\ChangerPseudoMembre\ChangerPseudoMembreCommand;
use App\Shared\Application\Bus\CommandBusInterface;

/**
 * Anti-corruption vers `Salle` : traduit le port d'`Identite` en commande publiee par `Salle`. Imbriquee dans la
 * transaction de la commande d'`Identite` : si la salle refuse, le joueur n'est pas renomme non plus.
 */
final readonly class PseudoDansSalleAcl implements PseudoDansSalle
{
    public function __construct(private CommandBusInterface $commandes)
    {
    }

    public function renommerMembre(string $joueurId, string $pseudo): void
    {
        $this->commandes->dispatch(new ChangerPseudoMembreCommand($joueurId, $pseudo));
    }
}
