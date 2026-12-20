<?php

declare(strict_types=1);

namespace App\Salle\Application\Command\LancerPartie;

use App\Shared\Application\Bus\CommandInterface;

final readonly class LancerPartieCommand implements CommandInterface
{
    public function __construct(public string $code, public string $joueurId, public string $jeu)
    {
    }
}
