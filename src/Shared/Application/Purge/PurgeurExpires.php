<?php

declare(strict_types=1);

namespace App\Shared\Application\Purge;

/**
 * Un contexte qui sait supprimer ce qui a expire chez lui (salles, joueurs). `app:purger-expires` les appelle tous ; la
 * justesse des lectures n'en depend pas (chaque lecture filtre deja sur `expire_le`) : la purge ne fait que liberer la base.
 */
interface PurgeurExpires
{
    /** Ce que le contexte purge, pour le compte rendu (« salles », « joueurs »). */
    public function nom(): string;

    /** Supprime ce qui a expire a cet instant, rend le nombre d'elements supprimes. */
    public function purger(\DateTimeImmutable $maintenant): int;
}
