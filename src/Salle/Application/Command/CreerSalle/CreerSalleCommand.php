<?php

declare(strict_types=1);

namespace App\Salle\Application\Command\CreerSalle;

use App\Shared\Application\Bus\CommandInterface;

/** Le joueur vient du jeton (jamais du corps) ; le pseudo est celui du corps ou, a defaut, celui du joueur (resolu par le controller). */
final readonly class CreerSalleCommand implements CommandInterface
{
    public function __construct(public string $joueurId, public ?string $pseudo)
    {
    }
}
