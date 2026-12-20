<?php

declare(strict_types=1);

namespace App\Jeu\Application\Command\QuitterPartie;

use App\Shared\Application\Bus\CommandInterface;

/** Un membre a quitte la salle qui jouait cette partie : il n'y joue plus. `membreId` est l'identifiant PUBLIC du membre. */
final readonly class QuitterPartieCommand implements CommandInterface
{
    public function __construct(public string $partieId, public string $membreId)
    {
    }
}
