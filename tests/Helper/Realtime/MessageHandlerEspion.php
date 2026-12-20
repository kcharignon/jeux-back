<?php

declare(strict_types=1);

namespace App\Tests\Helper\Realtime;

use App\Shared\Application\Realtime\Connexion;
use App\Shared\Application\Realtime\Message;
use App\Shared\Application\Realtime\MessageHandler;

/** Double d'un handler de message : note ce qu'il recoit, et peut echouer a la demande (une fois ou toujours). */
final class MessageHandlerEspion implements MessageHandler
{
    /** @var list<Message> */
    private array $recus = [];
    /** @var list<Connexion> */
    private array $fermees = [];
    /** @var list<\Throwable> */
    private array $echecs = [];
    private ?\Throwable $echecALaFermeture = null;

    /** @param list<string> $types */
    public function __construct(private readonly array $types)
    {
    }

    /** Les prochains appels a `traiter` levent ces exceptions, dans l'ordre ; ensuite il reussit. */
    public function echouerAvec(\Throwable ...$echecs): void
    {
        $this->echecs = array_values($echecs);
    }

    public function echouerALaFermeture(\Throwable $echec): void
    {
        $this->echecALaFermeture = $echec;
    }

    public function types(): array
    {
        return $this->types;
    }

    public function traiter(Connexion $connexion, Message $message): void
    {
        $this->recus[] = $message;
        $echec = array_shift($this->echecs);
        if (null !== $echec) {
            throw $echec;
        }
    }

    public function surFermeture(Connexion $connexion): void
    {
        $this->fermees[] = $connexion;
        if (null !== $this->echecALaFermeture) {
            throw $this->echecALaFermeture;
        }
    }

    /** @return list<Message> */
    public function recus(): array
    {
        return $this->recus;
    }

    /** @return list<Connexion> */
    public function fermees(): array
    {
        return $this->fermees;
    }
}
