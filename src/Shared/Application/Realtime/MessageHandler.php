<?php

declare(strict_types=1);

namespace App\Shared\Application\Realtime;

/**
 * Le point d'entree d'un contexte dans le serveur temps reel : il declare les types de message du client qu'il prend en
 * charge et les traduit en commandes ou requetes sur les memes bus que l'API (jamais de regle metier ici). Une
 * `ExceptionMetier` levee devient un message `error` au client.
 */
interface MessageHandler
{
    /** @return list<string> les types de message du client que ce handler traite (`room.join`) */
    public function types(): array;

    /** Un message DEJA valide par son schema, d'une connexion authentifiee. */
    public function traiter(Connexion $connexion, Message $message): void;

    /** La connexion est fermee : liberer ce qu'elle suivait. */
    public function surFermeture(Connexion $connexion): void;
}
