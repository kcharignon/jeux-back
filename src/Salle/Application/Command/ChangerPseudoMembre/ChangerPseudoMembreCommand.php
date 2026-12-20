<?php

declare(strict_types=1);

namespace App\Salle\Application\Command\ChangerPseudoMembre;

use App\Shared\Application\Bus\CommandInterface;

/** Publiee pour `Identite` (adaptateur `Infrastructure/Acl/` d'`Identite`) : le joueur a change de pseudo. */
final readonly class ChangerPseudoMembreCommand implements CommandInterface
{
    public function __construct(public string $joueurId, public string $pseudo)
    {
    }
}
