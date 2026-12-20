<?php

declare(strict_types=1);

namespace App\Salle\Application\Command\TerminerPartie;

use App\Shared\Application\Bus\CommandInterface;

/** Le jeu dit que la partie est finie ; la salle qui la portait la rend. */
final readonly class TerminerPartieCommand implements CommandInterface
{
    public function __construct(public string $partieId)
    {
    }
}
