<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Realtime;

use Amp\Websocket\WebsocketClient;
use Amp\Websocket\WebsocketException;
use App\Shared\Application\Realtime\CodeFermeture;
use App\Shared\Application\Realtime\Connexion;
use App\Shared\Application\Realtime\Message;
use Revolt\EventLoop;

/** Une connexion amphp vue des contextes. L'envoi ne bloque personne : un client lent ne retient pas les autres, et l'ordre est conserve. */
final class ConnexionAmp implements Connexion
{
    public function __construct(private readonly WebsocketClient $client, private readonly string $joueurId)
    {
    }

    public function id(): int
    {
        return $this->client->getId();
    }

    public function joueurId(): string
    {
        return $this->joueurId;
    }

    public function envoyer(Message $message): void
    {
        if ($this->client->isClosed()) {
            return;
        }
        $texte = $message->versJson();
        // Les ecritures d'un meme client sont chainees dans l'ordre des appels : mettre en file ne les reordonne pas.
        EventLoop::queue(function () use ($texte): void {
            try {
                $this->client->sendText($texte);
            } catch (WebsocketException) {
                // Coupure en cours : la fermeture nettoie, rien a faire ici.
            }
        });
    }

    public function fermer(CodeFermeture $code): void
    {
        self::fermerClient($this->client, $code);
    }

    /** Ferme avec un code du protocole ; un client deja parti (ou qui ne repond plus) n'est pas une erreur. */
    public static function fermerClient(WebsocketClient $client, CodeFermeture $code): void
    {
        try {
            $client->close($code->value, $code->raison());
        } catch (WebsocketException) {
            // Deja ferme par l'autre cote : rien a faire.
        }
    }
}
