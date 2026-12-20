<?php

declare(strict_types=1);

namespace App\Tests\Helper\Realtime;

use App\Shared\Application\Realtime\CodeFermeture;
use App\Shared\Application\Realtime\Connexion;
use App\Shared\Application\Realtime\Message;

/** Double d'une connexion temps reel : garde ce que le serveur lui a envoye et la fermeture demandee. */
final class ConnexionEnregistree implements Connexion
{
    /** @var list<Message> */
    private array $messages = [];
    private ?CodeFermeture $fermeture = null;

    public function __construct(private readonly int $id, private readonly string $joueurId)
    {
    }

    public function id(): int
    {
        return $this->id;
    }

    public function joueurId(): string
    {
        return $this->joueurId;
    }

    public function envoyer(Message $message): void
    {
        $this->messages[] = $message;
    }

    public function fermer(CodeFermeture $code): void
    {
        $this->fermeture = $code;
    }

    /** @return list<Message> */
    public function messages(): array
    {
        return $this->messages;
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_map(static fn (Message $m): string => $m->type, $this->messages);
    }

    public function fermeture(): ?CodeFermeture
    {
        return $this->fermeture;
    }

    /** Oublie ce qui a ete recu jusqu'ici (pour n'asserter que sur la suite). */
    public function vider(): void
    {
        $this->messages = [];
    }
}
