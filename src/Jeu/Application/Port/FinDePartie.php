<?php

declare(strict_types=1);

namespace App\Jeu\Application\Port;

/** La partie vient de se terminer : celui qui la porte (la salle) doit en etre prevenu, dans la meme transaction. Sans effet s'il l'est deja. */
interface FinDePartie
{
    public function terminer(string $partieId): void;
}
