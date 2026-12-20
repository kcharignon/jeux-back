<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Realtime;

use App\Shared\Application\Realtime\Connexion;

/** Une connexion qui suit une partie, en tant que ce membre (identifiant PUBLIC), et ou elle en est : `seq` = derniere action vue. */
final class AbonneDePartie
{
    public function __construct(public readonly Connexion $connexion, public readonly string $membreId, public int $seq)
    {
    }
}
