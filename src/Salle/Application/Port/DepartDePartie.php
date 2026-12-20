<?php

declare(strict_types=1);

namespace App\Salle\Application\Port;

/** Un membre quitte la salle pendant une partie : le jeu en est prevenu, dans la meme transaction. Sans effet s'il ne jouait pas. */
interface DepartDePartie
{
    /** @param string $membreId l'identifiant PUBLIC du membre */
    public function partir(string $partieId, string $membreId): void;
}
