<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Acl;

use App\Identite\Application\Command\ProlongerJoueurJusqua\ProlongerJoueurJusquaCommand;
use App\Salle\Application\Port\ProlongationJoueur;
use App\Shared\Application\Bus\CommandBusInterface;

/**
 * Anti-corruption vers `Identite` : traduit le port de `Salle` en cas d'usage publie par `Identite`. Imbrique dans la
 * transaction de la commande de salle : si la salle est refusee ou si l'une des deux ecritures echoue, aucune ne reste.
 */
final readonly class ProlongationJoueurAcl implements ProlongationJoueur
{
    public function __construct(private CommandBusInterface $commandes)
    {
    }

    public function prolongerJusqua(string $joueurId, \DateTimeImmutable $instant): void
    {
        $this->commandes->dispatch(new ProlongerJoueurJusquaCommand($joueurId, $instant));
    }
}
