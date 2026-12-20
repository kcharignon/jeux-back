<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Realtime;

use Amp\DeferredFuture;
use Amp\Http\Server\DefaultErrorHandler;
use Amp\Http\Server\Request;
use Amp\Http\Server\RequestHandler;
use Amp\Http\Server\Response;
use Amp\Http\Server\SocketHttpServer;
use Amp\Socket\InternetAddress;
use Amp\Websocket\ConstantRateLimit;
use Amp\Websocket\Parser\Rfc6455ParserFactory;
use Amp\Websocket\Server\AllowOriginAcceptor;
use Amp\Websocket\Server\Rfc6455Acceptor;
use Amp\Websocket\Server\Rfc6455ClientFactory;
use Amp\Websocket\Server\Websocket;
use Amp\Websocket\WebsocketRateLimit;
use App\Shared\Application\Realtime\Message;
use App\Shared\Application\Realtime\TacheServeur;
use Psr\Log\LoggerInterface;
use Revolt\EventLoop;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Le serveur WebSocket : un seul processus, une boucle d'evenements (ADR 0003). Il ecoute `/ws`, repond `204` sur `/sante` (pour
 * la verification de Docker) et s'arrete proprement : `server.shutdown` a tous, fermeture 1001, taches de fond arretees. Il sort
 * seul (code 0, Docker le relance) quand sa memoire depasse le plafond : mieux qu'une fuite lente jusqu'a l'arret brutal.
 */
final class ServeurTempsReel
{
    public const PLAFOND_MEMOIRE_OCTETS = 128 * 1024 * 1024;
    public const RECONNEXION_DANS_SECONDES = 5;
    public const TAILLE_MAX_MESSAGE = 16 * 1024;

    /** @var DeferredFuture<null>|null */
    private ?DeferredFuture $arret = null;

    /** @param iterable<TacheServeur> $taches */
    public function __construct(
        private readonly GestionnaireDeConnexion $gestionnaire,
        private readonly RegistreDesConnexions $registre,
        #[AutowireIterator('app.realtime.tache')] private readonly iterable $taches,
        private readonly LoggerInterface $logger,
        /** Plafond de bas niveau d'amphp (octets et trames par seconde) : un filet sous le plafond par message du protocole. `null` : celui d'amphp. */
        private readonly ?WebsocketRateLimit $limiteDeTrames = null,
    ) {
    }

    /**
     * Demarre et ne rend la main qu'a l'arret (signal ou memoire). `$port` a 0 : un port libre, rendu par `$surPret`.
     *
     * @param int<0, 65535>            $port
     * @param list<string>             $origines origines autorisees (`Origin`) : celle du front
     * @param (\Closure(int): void)|null $surPret  appelee avec le port reellement ecoute
     */
    public function executer(string $hote, int $port, array $origines, ?\Closure $surPret = null, int $plafondMemoire = self::PLAFOND_MEMOIRE_OCTETS, float $intervalleSurveillance = 10.0): void
    {
        // Pas de limite par adresse : derriere le reverse proxy (Caddy) tous les clients ont la meme. Le plafond par joueur la remplace.
        $serveur = SocketHttpServer::createForDirectAccess($this->logger, enableCompression: false, connectionLimit: 1000, connectionLimitPerIp: 1000);
        $serveur->expose(new InternetAddress($hote, $port));

        $websocket = new Websocket(
            $serveur,
            $this->logger,
            new AllowOriginAcceptor($origines, acceptor: new Rfc6455Acceptor()),
            $this->gestionnaire,
            null,
            new Rfc6455ClientFactory(rateLimit: $this->limiteDeTrames ?? new ConstantRateLimit(), parserFactory: new Rfc6455ParserFactory(messageSizeLimit: self::TAILLE_MAX_MESSAGE, frameSizeLimit: self::TAILLE_MAX_MESSAGE)),
        );
        $serveur->start(
            new class($websocket) implements RequestHandler {
                public function __construct(private readonly Websocket $websocket)
                {
                }

                public function handleRequest(Request $request): Response
                {
                    return match ($request->getUri()->getPath()) {
                        '/ws' => $this->websocket->handleRequest($request),
                        '/sante' => new Response(204),
                        default => new Response(404),
                    };
                }
            },
            new DefaultErrorHandler(),
        );

        foreach ($this->taches as $tache) {
            $tache->demarrer();
        }

        /** @var DeferredFuture<null> $arret */
        $arret = new DeferredFuture();
        $this->arret = $arret;
        $arreter = fn () => $this->arreter();
        $signaux = [EventLoop::onSignal(\SIGTERM, $arreter), EventLoop::onSignal(\SIGINT, $arreter)];
        $surveillance = EventLoop::repeat($intervalleSurveillance, function () use ($plafondMemoire): void {
            if (memory_get_usage(true) > $plafondMemoire) {
                $this->logger->warning('Memoire au-dessus du plafond : arret propre pour que Docker relance le processus.', ['octets' => memory_get_usage(true)]);
                $this->arreter();
            }
        });

        $this->logger->info('Serveur temps reel pret.', ['port' => $port]);
        if (null !== $surPret) {
            $surPret($this->portEcoute($serveur));
        }
        $arret->getFuture()->await();

        // Arret annonce : les clients savent quand revenir, puis 1001 (le serveur ferme chaque connexion en s'arretant).
        EventLoop::cancel($surveillance);
        foreach ($signaux as $signal) {
            EventLoop::cancel($signal);
        }
        foreach ($this->registre->toutes() as $connexion) {
            $connexion->envoyer(new Message('server.shutdown', ['reconnexionDans' => self::RECONNEXION_DANS_SECONDES]));
        }
        foreach ($this->taches as $tache) {
            $tache->arreter();
        }
        \Amp\delay(0.2); // laisse partir `server.shutdown` avant la fermeture
        $serveur->stop();
        $this->logger->info('Serveur temps reel arrete.');
    }

    public function arreter(): void
    {
        if (null !== $this->arret && !$this->arret->isComplete()) {
            $this->arret->complete();
        }
    }

    /** Le port reellement ecoute (celui que l'on a demande, ou le port libre choisi par le systeme quand on a demande 0). */
    private function portEcoute(SocketHttpServer $serveur): int
    {
        $adresse = $serveur->getServers()[0]->getAddress();
        \assert($adresse instanceof InternetAddress);

        return $adresse->getPort();
    }
}
