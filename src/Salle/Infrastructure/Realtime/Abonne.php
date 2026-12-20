<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Realtime;

use App\Shared\Application\Realtime\Connexion;

/** Une connexion qui suit une salle, et ou elle en est : `seq` = dernier evenement de la salle qu'elle a recu. */
final class Abonne
{
    public function __construct(public readonly Connexion $connexion, public readonly string $membreId, public int $seq)
    {
    }
}
