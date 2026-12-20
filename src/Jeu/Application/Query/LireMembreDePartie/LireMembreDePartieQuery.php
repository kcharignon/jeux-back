<?php

declare(strict_types=1);

namespace App\Jeu\Application\Query\LireMembreDePartie;

use App\Shared\Application\Bus\QueryInterface;

/** Qui est ce joueur (uuid : un secret, jamais renvoye) dans la partie ? Sert a autoriser `game.join`. */
final readonly class LireMembreDePartieQuery implements QueryInterface
{
    public function __construct(public string $partieId, public string $joueurId)
    {
    }
}
