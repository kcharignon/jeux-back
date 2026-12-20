<?php

declare(strict_types=1);

namespace App\Shared\Application\Realtime;

/**
 * Une connexion WebSocket authentifiee, vue par les adaptateurs des contextes. `joueurId` est un SECRET (uuid) : il sert a
 * poser des requetes, jamais a etre envoye, journalise ou diffuse.
 */
interface Connexion
{
    /** Identifiant propre a cette connexion (un joueur peut en avoir plusieurs : onglets, appareils). */
    public function id(): int;

    public function joueurId(): string;

    /** Sans attente et sans erreur : une connexion deja fermee ignore le message. L'ordre d'envoi est conserve. */
    public function envoyer(Message $message): void;

    /** Ferme avec un code du protocole (`CodeFermeture`). */
    public function fermer(CodeFermeture $code): void;
}
