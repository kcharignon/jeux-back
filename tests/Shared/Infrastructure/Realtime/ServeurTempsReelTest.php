<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Realtime;

use Amp\DeferredFuture;
use Amp\Future;
use Amp\Http\Client\HttpClientBuilder;
use Amp\Http\Client\Request;
use Amp\TimeoutCancellation;
use Amp\Websocket\Client\WebsocketConnectException;
use Amp\Websocket\Client\WebsocketConnection;
use Amp\Websocket\Client\WebsocketHandshake;
use Amp\Websocket\ConstantRateLimit;
use Amp\Websocket\WebsocketClosedException;
use App\Shared\Application\Realtime\Authentificateur;
use App\Shared\Infrastructure\Persistance\Colonne;
use App\Shared\Infrastructure\Realtime\GestionnaireDeConnexion;
use App\Shared\Infrastructure\Realtime\RegistreDesConnexions;
use App\Shared\Infrastructure\Realtime\ServeurTempsReel;
use App\Shared\Infrastructure\Realtime\TraiteurDeMessages;
use App\Shared\Infrastructure\Realtime\ValidateurDeMessages;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\Realtime\AuthentificateurEnMemoire;
use App\Tests\Helper\Realtime\MessageHandlerEspion;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Contracts\Service\ResetInterface;

use function Amp\async;
use function Amp\delay;
use function Amp\Websocket\Client\connect;

/**
 * Le vrai serveur WebSocket (amphp) dans ce processus, sur un port libre, face a un vrai client : poignee de main, `hello`,
 * plafonds, silence, arret. Sans base (les doubles remplacent l'authentification et la salle) ; la salle de bout en bout est
 * dans `tests/Kernel/TempsReelTest.php`. Chaque message du serveur est rejoue contre son schema.
 */
final class ServeurTempsReelTest extends TestCase
{
    private const ORIGINE = 'http://localhost:18173';
    private const TICKET = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private ServeurTempsReel $serveur;
    private RegistreDesConnexions $registre;
    private MessageHandlerEspion $salle;
    private AuthentificateurEnMemoire $auth;
    /** @var Future<mixed> */
    private Future $fin;
    private int $port;
    /** @var list<WebsocketConnection> */
    private array $clients = [];

    protected function setUp(): void
    {
        $this->auth = new AuthentificateurEnMemoire();
        $this->auth->accepter(self::TICKET, 'uuid-lea');
    }

    protected function tearDown(): void
    {
        // Les clients ferment d'abord : le serveur qui s'arrete n'attend pas la reponse d'un client qui ne lit plus.
        foreach ($this->clients as $client) {
            $client->close();
        }
        $this->serveur->arreter();
        $this->fin->await();
    }

    private function demarrer(int $connexionsParJoueur = 8, float $silence = 60.0, float $hello = 5.0, int $rafale = 40, float $parSeconde = 20.0, int $plafondMemoire = ServeurTempsReel::PLAFOND_MEMOIRE_OCTETS, ?Authentificateur $auth = null): void
    {
        $validateur = new ValidateurDeMessages(__DIR__.'/../../../../docs/realtime/schemas');
        $logger = new NullLogger();
        $auth ??= $this->auth;
        $this->registre = new RegistreDesConnexions();
        $this->salle = new MessageHandlerEspion(['room.join', 'room.leave']);
        $traiteur = new TraiteurDeMessages($validateur, $auth, [$this->salle], new class implements ResetInterface {
            public function reset(): void
            {
            }
        }, $logger);
        $this->serveur = new ServeurTempsReel(
            new GestionnaireDeConnexion($validateur, $auth, $traiteur, $this->registre, $logger, new FrozenClock(), $connexionsParJoueur, $silence, $hello, $rafale, $parSeconde),
            $this->registre,
            [],
            $logger,
            new ConstantRateLimit(framesPerSecondLimit: 1_000_000), // le plafond d'amphp (100 trames/s) n'est pas ce qu'on mesure ici
        );

        $pret = new DeferredFuture();
        $serveur = $this->serveur;
        $this->fin = async(static fn () => $serveur->executer('127.0.0.1', 0, [self::ORIGINE], static fn (int $port) => $pret->complete($port), $plafondMemoire, 0.05));
        $port = $pret->getFuture()->await();
        self::assertIsInt($port);
        $this->port = $port;
    }

    private function connecter(string $origine = self::ORIGINE): WebsocketConnection
    {
        return $this->clients[] = connect(new WebsocketHandshake('ws://127.0.0.1:'.$this->port.'/ws', ['Origin' => $origine]));
    }

    /** @param array<string, mixed>|string $message */
    private function envoyer(WebsocketConnection $client, array|string $message): void
    {
        $client->sendText(is_string($message) ? $message : json_encode($message, \JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> le message suivant du serveur, verifie contre son schema */
    private function lire(WebsocketConnection $client): array
    {
        $message = $client->receive(new TimeoutCancellation(3));
        self::assertNotNull($message, 'Le serveur a ferme la connexion au lieu de repondre.');

        return SchemasDuProtocole::verifier($message->buffer());
    }

    private function hello(WebsocketConnection $client, string $ticket = self::TICKET): void
    {
        $this->envoyer($client, ['v' => 1, 'type' => 'hello', 'payload' => ['ticket' => $ticket]]);
    }

    private function accueillir(): WebsocketConnection
    {
        $client = $this->connecter();
        $this->hello($client);
        self::assertSame('welcome', $this->lire($client)['type']);

        return $client;
    }

    /** Attend la fermeture decidee par le serveur et rend son code. */
    private function codeDeFermeture(WebsocketConnection $client): int
    {
        self::assertNull($client->receive(new TimeoutCancellation(3)), 'Une fermeture etait attendue.');

        return $client->getCloseInfo()->getCode();
    }

    public function testLeServeurRepondSanteEt404(): void
    {
        $this->demarrer();
        $http = HttpClientBuilder::buildDefault();

        self::assertSame(204, $http->request(new Request('http://127.0.0.1:'.$this->port.'/sante'))->getStatus());
        self::assertSame(404, $http->request(new Request('http://127.0.0.1:'.$this->port.'/autre'))->getStatus());
    }

    public function testUneOrigineInconnueEstRefusee(): void
    {
        $this->demarrer();

        try {
            $this->connecter('https://pirate.example');
            self::fail('La poignee de main aurait du etre refusee.');
        } catch (WebsocketConnectException $e) {
            self::assertSame(403, $e->getResponse()->getStatus());
        }
    }

    public function testUnBonTicketOuvreLaConnexionEtLeServeurSePresente(): void
    {
        $this->demarrer();

        $client = $this->connecter();
        $this->hello($client);
        $welcome = $this->lire($client);

        self::assertSame('welcome', $welcome['type']);
        self::assertIsArray($welcome['payload']);
        self::assertSame(1, $welcome['payload']['version']);
        self::assertSame('2026-12-20T12:00:00.000Z', $welcome['payload']['heureServeur']);
        self::assertSame(25, $welcome['payload']['pingSecondes']);
        self::assertSame(60, $welcome['payload']['silenceMaxSecondes']);
        self::assertSame(1, count($this->registre->toutes()));
        self::assertSame(['uuid-lea'], $this->auth->activites());
    }

    public function testUnTicketInconnuFermeAvec4001(): void
    {
        $this->demarrer();
        $client = $this->connecter();

        $this->hello($client, 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb');

        self::assertSame(4001, $this->codeDeFermeture($client));
    }

    public function testUnPremierMessageQuiNEstPasHelloFermeAvec4004(): void
    {
        $this->demarrer();
        $client = $this->connecter();

        $this->envoyer($client, ['v' => 1, 'type' => 'ping', 'id' => 'p1', 'payload' => new \stdClass()]);

        self::assertSame(4004, $this->codeDeFermeture($client));
    }

    public function testUnClientQuiFermeAvantLeHelloNeLaisseRien(): void
    {
        $this->demarrer();
        $client = $this->connecter();

        $client->close();
        delay(0.1);

        self::assertCount(0, $this->registre->toutes());
    }

    public function testSansHelloLaConnexionEstFermeeAvec4004(): void
    {
        $this->demarrer(hello: 0.3);

        self::assertSame(4004, $this->codeDeFermeture($this->connecter()));
    }

    public function testUnPremierMessageIllisibleOuBinaireFermeAvec4005(): void
    {
        $this->demarrer();

        $illisible = $this->connecter();
        $this->envoyer($illisible, 'pas du json');
        self::assertSame(4005, $this->codeDeFermeture($illisible));

        $binaire = $this->connecter();
        $binaire->sendBinary('01');
        self::assertSame(4005, $this->codeDeFermeture($binaire));
    }

    public function testUneAutreVersionFermeAvec4002(): void
    {
        $this->demarrer();
        $client = $this->connecter();

        $this->envoyer($client, ['v' => 2, 'type' => 'hello', 'payload' => ['ticket' => self::TICKET]]);

        self::assertSame(4002, $this->codeDeFermeture($client));
    }

    public function testUneAuthentificationEnPanneFermeAvec1011SansDireLeTicket(): void
    {
        $this->demarrer(auth: new class implements Authentificateur {
            public function authentifier(string $ticket): ?string
            {
                throw new \RuntimeException('base en panne');
            }

            public function signalerActivite(string $joueurId): void
            {
            }
        });
        $client = $this->connecter();

        $this->hello($client);

        self::assertSame(1011, $this->codeDeFermeture($client));
    }

    public function testLaNeuviemeConnexionDUnJoueurEstRefuseeAvec4003(): void
    {
        // Given un plafond de deux connexions par joueur (8 en production)
        $this->demarrer(connexionsParJoueur: 2);
        $premiere = $this->accueillir();
        $deuxieme = $this->accueillir();

        // When une troisieme arrive pour le meme joueur
        $troisieme = $this->connecter();
        $this->hello($troisieme);

        // Then elle est fermee (4003), les deux premieres vivent
        self::assertSame(4003, $this->codeDeFermeture($troisieme));
        $this->envoyer($premiere, ['v' => 1, 'type' => 'ping', 'id' => 'p1', 'payload' => new \stdClass()]);
        self::assertSame('pong', $this->lire($premiere)['type']);
        self::assertFalse($deuxieme->isClosed());
    }

    public function testUneFermetureLibereLaPlace(): void
    {
        $this->demarrer(connexionsParJoueur: 1);
        $premiere = $this->accueillir();
        $premiere->close();
        delay(0.1);

        // La place est libre : une autre connexion passe
        $suivante = $this->accueillir();

        self::assertFalse($suivante->isClosed());
        self::assertCount(1, $this->registre->toutes());
    }

    public function testLeSilenceFermeAvec4008(): void
    {
        $this->demarrer(silence: 0.4);
        $client = $this->accueillir();

        self::assertSame(4008, $this->codeDeFermeture($client));
    }

    public function testPingRecoitPongEtUnTypeDeSalleVaAuHandler(): void
    {
        $this->demarrer();
        $client = $this->accueillir();

        $this->envoyer($client, ['v' => 1, 'type' => 'ping', 'id' => 'p1', 'payload' => new \stdClass()]);
        $this->envoyer($client, ['v' => 1, 'type' => 'room.join', 'id' => 'c1', 'payload' => ['code' => 'K7M2QX']]);
        $pong = $this->lire($client);
        delay(0.05);

        self::assertSame('pong', $pong['type']);
        self::assertSame('p1', $pong['id']);
        self::assertCount(1, $this->salle->recus());
    }

    public function testUneTrameBinaireApresHelloRecoitUneErreur(): void
    {
        $this->demarrer();
        $client = $this->accueillir();

        $client->sendBinary('01');
        $erreur = $this->lire($client);

        self::assertSame('error', $erreur['type']);
        self::assertSame(['code' => 'REQUETE_INVALIDE'], $erreur['payload']);
    }

    public function testUnMessageDePlusDe16KioFermeAvec1009(): void
    {
        $this->demarrer();
        $client = $this->accueillir();

        try {
            $client->sendText(str_repeat('x', 16 * 1024 + 1));
        } catch (WebsocketClosedException) {
            // Le serveur a ferme avant la fin de l'envoi : c'est le but.
        }

        self::assertNull($client->receive(new TimeoutCancellation(3)));
        self::assertSame(1009, $client->getCloseInfo()->getCode());
    }

    public function testLeDebitEstPlafonneEtLAbusFermeAvec4006(): void
    {
        // Given une rafale de 5 messages et presque pas de recharge
        $this->demarrer(rafale: 5, parSeconde: 0.001);
        $client = $this->accueillir();

        // When le client envoie 30 pings d'un coup
        for ($i = 0; $i < 30; ++$i) {
            $this->envoyer($client, ['v' => 1, 'type' => 'ping', 'id' => 'p'.$i, 'payload' => new \stdClass()]);
        }

        // Then 5 pong, puis des TROP_DE_REQUETES, puis la fermeture 4006 apres 20 refus
        $types = [];
        while (null !== ($message = $client->receive(new TimeoutCancellation(3)))) {
            $decode = SchemasDuProtocole::verifier($message->buffer());
            $payload = $decode['payload'];
            self::assertIsArray($payload);
            $types[] = 'error' === $decode['type'] ? 'error:'.Colonne::texte($payload['code']) : Colonne::texte($decode['type']);
        }
        self::assertSame(array_merge(array_fill(0, 5, 'pong'), array_fill(0, 20, 'error:TROP_DE_REQUETES')), $types);
        self::assertSame(4006, $client->getCloseInfo()->getCode());
    }

    public function testLaFermetureDuClientNettoieLeRegistreEtPrevientLesHandlers(): void
    {
        $this->demarrer();
        $client = $this->accueillir();
        self::assertCount(1, $this->registre->toutes());

        $client->close();
        delay(0.2);

        self::assertCount(0, $this->registre->toutes());
        self::assertCount(1, $this->salle->fermees());
    }

    public function testSigtermAnnonceLArretPuisFermeAvec1001(): void
    {
        // Given deux clients connectes
        $this->demarrer();
        $premier = $this->accueillir();
        $second = $this->accueillir();

        // When le processus recoit SIGTERM (Docker, deploiement)
        posix_kill(posix_getpid(), \SIGTERM);

        // Then chacun recoit server.shutdown, puis la fermeture 1001 ; le serveur rend la main
        foreach ([$premier, $second] as $client) {
            $annonce = $this->lire($client);
            self::assertSame('server.shutdown', $annonce['type']);
            self::assertSame(['reconnexionDans' => 5], $annonce['payload']);
            self::assertSame(1001, $this->codeDeFermeture($client));
        }
        $this->fin->await();
    }

    public function testLeServeurSArreteSeulQuandSaMemoireDepasseLePlafond(): void
    {
        // Given un plafond de memoire derisoire : a la premiere surveillance (50 ms) le serveur s'arrete
        $this->demarrer(plafondMemoire: 1);
        $client = $this->accueillir();

        // Then il annonce l'arret, ferme, et rend la main sans qu'on l'y force
        self::assertSame('server.shutdown', $this->lire($client)['type']);
        self::assertSame(1001, $this->codeDeFermeture($client));
        $this->fin->await();
    }

    public function testLaMemoireResteStableSurTroisMilleMessages(): void
    {
        // Given un serveur sans plafond de debit (le plafond a son propre test) et un client echauffe
        $this->demarrer(rafale: 1_000_000, parSeconde: 1_000_000.0);
        $client = $this->accueillir();
        $ping = static fn (int $i): string => json_encode(['v' => 1, 'type' => 'ping', 'id' => 'p'.$i, 'payload' => new \stdClass()], \JSON_THROW_ON_ERROR);
        $lot = function (int $combien) use ($client, $ping): void {
            for ($i = 0; $i < $combien; ++$i) {
                $client->sendText($ping($i));
            }
            for ($i = 0; $i < $combien; ++$i) {
                self::assertNotNull($client->receive(new TimeoutCancellation(3)));
            }
        };
        $lot(500);
        gc_collect_cycles();
        $avant = memory_get_usage();

        // When 3 000 messages de plus passent (par lots de 100)
        for ($i = 0; $i < 30; ++$i) {
            $lot(100);
        }
        gc_collect_cycles();
        $apres = memory_get_usage();

        // Then la memoire n'a pas grandi de plus de 2 Mo (une fuite de 700 octets par message se verrait)
        self::assertLessThan(2 * 1024 * 1024, $apres - $avant, sprintf('La memoire a grandi de %d octets sur 3000 messages.', $apres - $avant));
    }
}
