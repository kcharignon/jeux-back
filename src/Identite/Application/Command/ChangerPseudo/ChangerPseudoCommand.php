<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\ChangerPseudo;

use App\Shared\Application\Bus\CommandInterface;

/** Le joueur vient du jeton (jamais du corps). */
final readonly class ChangerPseudoCommand implements CommandInterface
{
    public function __construct(public string $joueurId, public ?string $pseudo)
    {
    }
}
