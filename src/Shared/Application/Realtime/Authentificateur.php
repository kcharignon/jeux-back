<?php

declare(strict_types=1);

namespace App\Shared\Application\Realtime;

/** Le joueur d'une connexion : le ticket du `hello` le designe (implemente par `Identite`). */
interface Authentificateur
{
    /** L'identifiant du joueur, ou null si le ticket est mal forme, inconnu, deja utilise ou expire. Le ticket est consomme. */
    public function authentifier(string $ticket): ?string;

    /** Une connexion vivante est une activite du joueur : sa vie est repoussee (ADR 0007 point 4). Sans effet si le joueur n'existe plus. */
    public function signalerActivite(string $joueurId): void;
}
