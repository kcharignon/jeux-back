<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Realtime;

use App\Shared\Application\Realtime\Authentificateur;
use App\Shared\Application\Realtime\Connexion;
use App\Shared\Application\Realtime\Message;
use App\Shared\Application\Realtime\MessageHandler;
use App\Shared\Domain\Exception\ExceptionMetier;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Un message du client, apres le `hello` : validation par schema, puis le handler de son type. Discipline du processus long
 * (ADR 0003 point 7) : la base coupee est reessayee UNE fois (le message suivant d'un client ne doit pas echouer parce que
 * PostgreSQL a ferme la connexion), les services sont remis a zero entre deux messages, et une erreur ne sort jamais de
 * cette classe : le client recoit un `error`, le processus continue. Le contenu d'un message n'est jamais journalise.
 */
final class TraiteurDeMessages
{
    private const CODES_D_ERREUR = [
        'REQUETE_INVALIDE', 'PAS_DANS_LA_SALLE', 'SALLE_INTROUVABLE', 'TROP_DE_REQUETES', 'VERSION_NON_SUPPORTEE', 'ERREUR_INTERNE',
        'PARTIE_INTROUVABLE', 'ACTION_ILLEGALE', 'PAS_DEVINEUR', 'PARTIE_TERMINEE',
    ];

    /** @var array<string, MessageHandler> */
    private array $parType = [];
    /** @var list<MessageHandler> */
    private array $handlers = [];

    /** @param iterable<MessageHandler> $handlers */
    public function __construct(
        private readonly ValidateurDeMessages $validateur,
        private readonly Authentificateur $authentificateur,
        #[AutowireIterator('app.realtime.handler')] iterable $handlers,
        private readonly ResetInterface $resetter,
        private readonly LoggerInterface $logger,
    ) {
        foreach ($handlers as $handler) {
            $this->handlers[] = $handler;
            foreach ($handler->types() as $type) {
                $this->parType[$type] = $handler;
            }
        }
    }

    public function traiter(Connexion $connexion, string $texte): void
    {
        try {
            $message = $this->validateur->lire($texte);
        } catch (MessageRefuse $refus) {
            $connexion->envoyer(self::erreur($refus->erreur, $refus->id));

            return;
        }

        $handler = $this->parType[$message->type] ?? null;
        if (null === $handler && 'ping' !== $message->type) {
            // `hello` une seconde fois, ou un type que personne ne traite encore.
            $connexion->envoyer(self::erreur('REQUETE_INVALIDE', $message->id));

            return;
        }

        try {
            if (null === $handler) {
                $connexion->envoyer(new Message('pong', [], $message->id));
                // Une connexion vivante est une activite du joueur (ADR 0007 point 4) : sa vie est repoussee.
                Reessai::uneFoisSiBaseCoupee(fn () => $this->authentificateur->signalerActivite($connexion->joueurId()));
            } else {
                Reessai::uneFoisSiBaseCoupee(static fn () => $handler->traiter($connexion, $message));
            }
        } catch (ExceptionMetier $exception) {
            $code = in_array($exception->codeErreur(), self::CODES_D_ERREUR, true) ? $exception->codeErreur() : 'REQUETE_INVALIDE';
            $connexion->envoyer(self::erreur($code, $message->id));
        } catch (\Throwable $exception) {
            $this->logger->error('Message temps reel non traite.', ['type' => $message->type, 'exception' => $exception::class, 'message' => $exception->getMessage()]);
            $connexion->envoyer(self::erreur('ERREUR_INTERNE', $message->id));
        } finally {
            $this->resetter->reset();
        }
    }

    public function surFermeture(Connexion $connexion): void
    {
        foreach ($this->handlers as $handler) {
            try {
                $handler->surFermeture($connexion);
            } catch (\Throwable $exception) {
                $this->logger->error('Fermeture de connexion mal nettoyee.', ['exception' => $exception::class, 'message' => $exception->getMessage()]);
            }
        }
    }

    private static function erreur(string $code, ?string $id): Message
    {
        return new Message('error', ['code' => $code], $id);
    }
}
