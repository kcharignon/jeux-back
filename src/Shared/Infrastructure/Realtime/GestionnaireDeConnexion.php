<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Realtime;

use Amp\CancelledException;
use Amp\Http\Server\Request;
use Amp\Http\Server\Response;
use Amp\TimeoutCancellation;
use Amp\Websocket\Server\WebsocketClientHandler;
use Amp\Websocket\WebsocketClient;
use App\Shared\Application\Realtime\Authentificateur;
use App\Shared\Application\Realtime\CodeFermeture;
use App\Shared\Application\Realtime\Message;
use App\Shared\Domain\Interface\Clock;
use App\Shared\Infrastructure\Persistance\Colonne;
use Psr\Log\LoggerInterface;
use Revolt\EventLoop;

/**
 * La vie d'UNE connexion (docs/realtime/protocole.md) : `hello` sous 5 s, ticket a usage unique, plafond de connexions par joueur,
 * plafond de debit, silence, puis chaque message va au `TraiteurDeMessages`. Aucune regle metier ici.
 */
final class GestionnaireDeConnexion implements WebsocketClientHandler
{
    public const HELLO_SECONDES = 5.0;
    public const PING_SECONDES = 25;
    public const SILENCE_SECONDES = 60.0;
    public const CONNEXIONS_PAR_JOUEUR = 8;
    public const RAFALE = 40;
    public const MESSAGES_PAR_SECONDE = 20.0;
    /** Messages refuses pour debit apres lesquels la connexion est fermee (4006) : un client honnete n'y arrive pas. */
    public const REFUS_AVANT_FERMETURE = 20;

    public function __construct(
        private readonly ValidateurDeMessages $validateur,
        private readonly Authentificateur $authentificateur,
        private readonly TraiteurDeMessages $traiteur,
        private readonly RegistreDesConnexions $registre,
        private readonly LoggerInterface $logger,
        private readonly Clock $horloge,
        private readonly int $connexionsParJoueur = self::CONNEXIONS_PAR_JOUEUR,
        private readonly float $silenceSecondes = self::SILENCE_SECONDES,
        private readonly float $helloSecondes = self::HELLO_SECONDES,
        private readonly int $rafale = self::RAFALE,
        private readonly float $messagesParSeconde = self::MESSAGES_PAR_SECONDE,
    ) {
    }

    public function handleClient(WebsocketClient $client, Request $request, Response $response): void
    {
        $connexion = $this->accueillir($client);
        if (null === $connexion) {
            return;
        }

        $client->onClose(function () use ($connexion): void {
            $this->registre->retirer($connexion);
            $this->traiteur->surFermeture($connexion);
        });
        $connexion->envoyer(new Message('welcome', [
            'version' => Message::VERSION,
            'heureServeur' => $this->horloge->maintenant()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z'),
            'pingSecondes' => self::PING_SECONDES,
            'silenceMaxSecondes' => max(1, (int) ceil($this->silenceSecondes)),
        ]));

        $seau = new SeauDeJetons($this->rafale, $this->messagesParSeconde, static fn (): float => hrtime(true) / 1e9);
        $refus = 0;
        $fermeture = null;
        while (null === $fermeture) {
            try {
                $message = $client->receive(new TimeoutCancellation($this->silenceSecondes));
            } catch (CancelledException) {
                $fermeture = CodeFermeture::Silence;
                continue;
            }
            if (null === $message) {
                return; // le client a ferme
            }
            if (!$seau->essayer()) {
                $connexion->envoyer(new Message('error', ['code' => 'TROP_DE_REQUETES']));
                $fermeture = ++$refus >= self::REFUS_AVANT_FERMETURE ? CodeFermeture::TropDeRequetes : null;
                continue;
            }
            if ($message->isBinary()) {
                $connexion->envoyer(new Message('error', ['code' => 'REQUETE_INVALIDE']));
                continue;
            }
            $this->traiteur->traiter($connexion, $message->buffer());
        }
        $connexion->fermer($fermeture); // silence, ou abus de debit
    }

    /** `hello` : le premier message, et le seul avant l'authentification. Renvoie null (connexion fermee) au moindre ecart. */
    private function accueillir(WebsocketClient $client): ?ConnexionAmp
    {
        try {
            $premier = $client->receive(new TimeoutCancellation($this->helloSecondes));
        } catch (CancelledException) {
            $this->fermer($client, CodeFermeture::HelloAttendu);

            return null;
        }
        if (null === $premier) {
            return null;
        }
        if ($premier->isBinary()) {
            $this->fermer($client, CodeFermeture::MessageInvalide);

            return null;
        }

        try {
            $hello = $this->validateur->lire($premier->buffer());
        } catch (MessageRefuse $refus) {
            $this->fermer($client, 'VERSION_NON_SUPPORTEE' === $refus->erreur ? CodeFermeture::VersionNonSupportee : CodeFermeture::MessageInvalide);

            return null;
        }
        if ('hello' !== $hello->type) {
            $this->fermer($client, CodeFermeture::HelloAttendu);

            return null;
        }
        $ticket = Colonne::texte($hello->payload['ticket']); // le schema de `hello` l'exige

        try {
            $joueurId = Reessai::uneFoisSiBaseCoupee(fn (): ?string => $this->authentificateur->authentifier($ticket));
        } catch (\Throwable $exception) {
            // Jamais le ticket dans le journal : on ne dit que la nature de l'erreur.
            $this->logger->error('Authentification temps reel en echec.', ['exception' => $exception::class, 'message' => $exception->getMessage()]);
            $this->fermer($client, CodeFermeture::ErreurInterne);

            return null;
        }
        if (null === $joueurId) {
            $this->fermer($client, CodeFermeture::TicketInvalide);

            return null;
        }
        if ($this->registre->nombrePourJoueur($joueurId) >= $this->connexionsParJoueur) {
            $this->fermer($client, CodeFermeture::TropDeConnexions);

            return null;
        }

        $connexion = new ConnexionAmp($client, $joueurId);
        $this->registre->ajouter($connexion);

        return $connexion;
    }

    private function fermer(WebsocketClient $client, CodeFermeture $code): void
    {
        ConnexionAmp::fermerClient($client, $code);
    }
}
