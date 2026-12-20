<?php

declare(strict_types=1);

namespace App\Salle\Application\Command\RejoindreSalle;

use App\Shared\Application\Bus\CommandInterface;

/** `code` est tel que saisi (le domaine le normalise ou le declare introuvable) ; `pseudo` est ignore si le joueur est deja dans la salle. */
final readonly class RejoindreSalleCommand implements CommandInterface
{
    public function __construct(public string $code, public string $joueurId, public ?string $pseudo)
    {
    }
}
