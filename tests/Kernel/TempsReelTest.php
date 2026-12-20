<?php

declare(strict_types=1);

namespace App\Tests\Kernel;

use Amp\CancelledException;
use Amp\DeferredFuture;
use Amp\Future;
use Amp\TimeoutCancellation;
use Amp\Websocket\Client\WebsocketConnection;
use Amp\Websocket\Client\WebsocketHandshake;
use App\Shared\Infrastructure\Realtime\ServeurTempsReel;
use App\Tests\Helper\Base\ApiTestCase;
use App\Tests\Helper\Base\ConnexionAutonome;
use App\Tests\Shared\Infrastructure\Realtime\SchemasDuProtocole;
use Doctrine\DBAL\Connection;

use function Amp\async;
use function Amp\delay;
use function Amp\Websocket\Client\connect;

/**
 * Bout en bout du temps reel (JB-007) : le vrai serveur WebSocket dans ce processus, le vrai noyau (bus, base, securite), un
 * vrai client. Les joueurs et les salles viennent de l'API REST, comme pour le front ; chaque message du serveur est rejoue contre
 * son schema. Le journal est lu dans la transaction du test (meme connexion) ; seul `NOTIFY` part d'une autre connexion.
 */
final class TempsReelTest extends ApiTestCase
{
    private const ORIGINE = 'http://localhost:18173';

    private ServeurTempsReel $serveur;
    /** @var Future<mixed> */
    private Future $fin;
    private int $port;
    /** @var list<WebsocketConnection> */
    private array $clients = [];
    private string $debut;

    protected function setUp(): void
    {
        parent::setUp();
        $debut = $this->connexion()->fetchOne('SELECT clock_timestamp()');
        self::assertIsString($debut);
        $this->debut = $debut;

        $serveur = self::getContainer()->get(ServeurTempsReel::class);
        self::assertInstanceOf(ServeurTempsReel::class, $serveur);
        $this->serveur = $serveur;

        $pret = new DeferredFuture();
        $this->fin = async(static fn () => $serveur->executer('127.0.0.1', 0, [self::ORIGINE], static fn (int $port) => $pret->complete($port)));
        $port = $pret->getFuture()->await();
        self::assertIsInt($port);
        $this->port = $port;
    }

    protected function tearDown(): void
    {
        foreach ($this->clients as $client) {
            $this->vider($client);
            $client->close();
        }
        $this->serveur->arreter();
        $this->fin->await();
        parent::tearDown();
    }

    // ------------------------------------------------------------------ scenarios

    public function testLeParcoursEnDirectDeDeuxAmis(): void
    {
        // Given Lea qui a cree une salle (REST), connectee en direct et qui la suit depuis le seq 1 de sa lecture REST
        $lea = $this->creerJoueur('Léa');
        $salle = $this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($lea)));
        $code = $this->code($salle);
        $enLea = $this->connecter($lea);
        $this->envoyer($enLea, 'room.join', ['code' => $code, 'seq' => 1], 'c1');

        // Then pas de snapshot : elle est a jour ; l'accuse porte le seq, puis la presence (elle seule)
        self::assertSame(['ack', 'room.presence'], $this->types($enLea, 2));
        $moi = $this->idPublic($salle, 'Léa');

        // When Bruno rejoint par REST (seq 2) puis se connecte et suit la salle depuis ce seq
        $rejoindre = $this->json($this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($bruno = $this->creerJoueur('Bruno'))));
        self::assertSame(2, $rejoindre['seq']);
        $idBruno = $this->idPublic($rejoindre, 'Bruno');

        // Then Lea, sans rien demander, apprend son arrivee (NOTIFY du journal, pas un appel direct)
        $this->notifier($code);
        $arrivee = $this->lire($enLea);
        self::assertSame('room.event', $arrivee['type']);
        self::assertSame(2, $arrivee['seq']);
        self::assertEquals(['code' => $code, 'nom' => 'membre.arrive', 'donnees' => ['membre' => ['id' => $idBruno, 'pseudo' => 'Bruno', 'estHote' => false]]], $arrivee['payload']);

        // Et Bruno, connecte, voit les deux presents ; Lea aussi
        $enBruno = $this->connecter($bruno);
        $this->envoyer($enBruno, 'room.join', ['code' => $code, 'seq' => 2], 'c1');
        self::assertSame(['ack', 'room.presence'], $this->types($enBruno, 2));
        $presence = $this->lire($enLea);
        self::assertSame('room.presence', $presence['type']);
        self::assertEqualsCanonicalizing([$moi, $idBruno], $this->tableau($presence['payload'])['presents']);

        // When Bruno change de pseudo
        self::assertSame(200, $this->appeler('PUT', '/api/v1/moi/pseudo', ['pseudo' => 'Brunon'], $this->bearer($bruno))->getStatusCode());
        $this->notifier($code);

        // Then tous les deux recoivent le renommage avec le seq 3, et jamais un uuid de joueur
        foreach ([$enLea, $enBruno] as $client) {
            $evenement = $this->lire($client);
            self::assertSame(3, $evenement['seq']);
            // (le journal est en jsonb : l'ordre des cles n'est pas celui de l'ecriture)
            self::assertEquals(['code' => $code, 'nom' => 'membre.renomme', 'donnees' => ['membreId' => $idBruno, 'pseudo' => 'Brunon']], $evenement['payload']);
        }
    }

    public function testUnJoinSansSeqDonneLEtatEntierCalculePourLeDemandeur(): void
    {
        // Given Lea hote et Bruno invite
        [$lea, $bruno, $code] = $this->deuxAmisEnSalle();
        $enBruno = $this->connecter($bruno);

        // When Bruno suit la salle sans dire d'ou il vient
        $this->envoyer($enBruno, 'room.join', ['code' => $code], 'c1');

        // Then snapshot, ack, presence ; « estMoi » est vrai pour lui seul, et le seq est celui du journal
        $snapshot = $this->lire($enBruno);
        self::assertSame('room.snapshot', $snapshot['type']);
        $salleVue = $this->tableau($this->tableau($snapshot['payload'])['salle']);
        self::assertSame([['Léa', true, false], ['Bruno', false, true]], array_map(fn (mixed $j): array => [$this->tableau($j)['pseudo'], $this->tableau($j)['estHote'], $this->tableau($j)['estMoi']], $this->tableau($salleVue['joueurs'])));
        self::assertSame(2, $salleVue['seq']);
        self::assertSame(['ack', 'room.presence'], $this->types($enBruno, 2));
        self::assertStringNotContainsString($lea, (string) json_encode($snapshot));
        self::assertStringNotContainsString($bruno, (string) json_encode($snapshot));
    }

    public function testApresUneCoupureLeClientReprendSansTrou(): void
    {
        // Given Lea et Bruno connectes, Lea au seq 2
        [$lea, $bruno, $code] = $this->deuxAmisEnSalle();
        $enLea = $this->connecter($lea);
        $enBruno = $this->connecter($bruno);
        $this->envoyer($enLea, 'room.join', ['code' => $code, 'seq' => 2], 'c1');
        $this->envoyer($enBruno, 'room.join', ['code' => $code, 'seq' => 2], 'c1');
        $this->types($enLea, 2);
        $this->types($enBruno, 2);
        self::assertSame('room.presence', $this->lire($enLea)['type']); // Bruno est arrive : la presence de Lea a ete mise a jour

        // When la connexion de Lea tombe (tunnel, veille du telephone) : Bruno voit qu'elle est absente
        $enLea->close();
        $absente = $this->lire($enBruno);
        self::assertSame('room.presence', $absente['type']);
        self::assertCount(1, $this->tableau($this->tableau($absente['payload'])['presents']));

        // Et pendant ce temps, Bruno se renomme deux fois et Camille arrive (seq 3, 4, 5)
        $this->appeler('PUT', '/api/v1/moi/pseudo', ['pseudo' => 'Brun'], $this->bearer($bruno));
        $this->appeler('PUT', '/api/v1/moi/pseudo', ['pseudo' => 'Bruno2'], $this->bearer($bruno));
        $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($this->creerJoueur('Camille')));
        $this->notifier($code);
        self::assertSame([3, 4, 5], [$this->lire($enBruno)['seq'], $this->lire($enBruno)['seq'], $this->lire($enBruno)['seq']]);

        // Then Lea revient avec un nouveau ticket et son dernier seq : elle recoit EXACTEMENT 3, 4, 5, puis l'accuse, puis la presence
        $retour = $this->connecter($lea);
        $this->envoyer($retour, 'room.join', ['code' => $code, 'seq' => 2], 'c2');
        $recus = [$this->lire($retour), $this->lire($retour), $this->lire($retour)];
        self::assertSame(['room.event', 'room.event', 'room.event'], array_column($recus, 'type'));
        self::assertSame([3, 4, 5], array_column($recus, 'seq'));
        $accuse = $this->lire($retour);
        self::assertSame(['type' => 'ack', 'id' => 'c2', 'payload' => ['seq' => 5]], ['type' => $accuse['type'], 'id' => $accuse['id'], 'payload' => $accuse['payload']]);
        self::assertSame('room.presence', $this->lire($retour)['type']);
        self::assertSame('room.presence', $this->lire($enBruno)['type']); // Lea est de nouveau presente
    }

    public function testUnClientEnAvanceOuTropEnRetardRecoitUnInstantane(): void
    {
        // Given une salle au seq 2 et un client qui pretend etre au seq 999 (salle refaite, ou client ancien)
        [$lea, , $code] = $this->deuxAmisEnSalle();
        $enLea = $this->connecter($lea);

        $this->envoyer($enLea, 'room.join', ['code' => $code, 'seq' => 999], 'c1');

        // Then l'etat entier remplace le sien, et l'accuse dit ou l'on en est
        self::assertSame('room.snapshot', $this->lire($enLea)['type']);
        $accuse = $this->lire($enLea);
        self::assertSame(['seq' => 2], $accuse['payload']);
    }

    public function testQuitterLaSalleEstAnnonceEtCoupeLeFluxDuPartant(): void
    {
        // Given Lea et Bruno connectes et a jour
        [$lea, $bruno, $code] = $this->deuxAmisEnSalle();
        $enLea = $this->connecter($lea);
        $enBruno = $this->connecter($bruno);
        $this->envoyer($enLea, 'room.join', ['code' => $code, 'seq' => 2], 'c1');
        $this->envoyer($enBruno, 'room.join', ['code' => $code, 'seq' => 2], 'c1');
        $this->types($enLea, 2);
        $this->types($enBruno, 2);
        $this->lire($enLea); // presence a deux

        // When Bruno quitte la salle (REST)
        self::assertSame(204, $this->appeler('POST', '/api/v1/salles/'.$code.'/quitter', null, $this->bearer($bruno))->getStatusCode());
        $this->notifier($code);

        // Then les deux recoivent membre.parti ; Lea apprend qu'il n'est plus la ; Bruno ne recoit plus rien de cette salle
        $parti = $this->lire($enLea);
        self::assertSame('membre.parti', $this->tableau($parti['payload'])['nom']);
        self::assertSame('room.presence', $this->lire($enLea)['type']);
        self::assertSame('membre.parti', $this->tableau($this->lire($enBruno)['payload'])['nom']);
        $this->appeler('PUT', '/api/v1/moi/pseudo', ['pseudo' => 'Lea2'], $this->bearer($lea));
        $this->notifier($code);
        self::assertSame('membre.renomme', $this->tableau($this->lire($enLea)['payload'])['nom']);
        self::assertNull($this->lireOuRien($enBruno), 'Un ancien membre ne recoit plus rien de la salle.');
    }

    public function testUneSalleInconnueOuQuiNEstPasLaSienneEstRefuseeSansCouperLaConnexion(): void
    {
        // Given Lea dans sa salle et Camille, qui n'en fait pas partie
        $lea = $this->creerJoueur('Léa');
        $code = $this->code($this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($lea))));
        $camille = $this->creerJoueur('Camille');
        $enCamille = $this->connecter($camille);

        // When Camille essaie de suivre la salle de Lea, puis une salle qui n'existe pas
        $this->envoyer($enCamille, 'room.join', ['code' => $code], 'c1');
        $this->envoyer($enCamille, 'room.join', ['code' => 'ZZZZZZ'], 'c2');

        // Then deux refus avec leur id, et la connexion vit toujours
        $refus1 = $this->lire($enCamille);
        $refus2 = $this->lire($enCamille);
        self::assertSame(['error', 'c1', ['code' => 'PAS_DANS_LA_SALLE']], [$refus1['type'], $refus1['id'], $refus1['payload']]);
        self::assertSame(['error', 'c2', ['code' => 'SALLE_INTROUVABLE']], [$refus2['type'], $refus2['id'], $refus2['payload']]);
        $this->envoyer($enCamille, 'ping', [], 'p1');
        self::assertSame('pong', $this->lire($enCamille)['type']);
    }

    public function testNeFermerQueSonOngletGardeLaPresence(): void
    {
        // Given Lea sur deux appareils, Bruno sur un
        [$lea, $bruno, $code] = $this->deuxAmisEnSalle();
        $telephone = $this->connecter($lea);
        $ordinateur = $this->connecter($lea);
        $enBruno = $this->connecter($bruno);
        foreach ([$telephone, $ordinateur, $enBruno] as $client) {
            $this->envoyer($client, 'room.join', ['code' => $code, 'seq' => 2], 'c1');
        }
        $this->types($enBruno, 2);
        delay(0.1);

        // When elle ferme son telephone
        $this->vider($telephone);
        $telephone->close();

        // Then Bruno la voit toujours presente (via l'ordinateur) : la derniere presence recue a deux membres
        $derniere = null;
        while (null !== ($message = $this->lireOuRien($enBruno))) {
            $derniere = $message;
        }
        self::assertNotNull($derniere);
        self::assertSame('room.presence', $derniere['type']);
        self::assertCount(2, $this->tableau($this->tableau($derniere['payload'])['presents']));
    }

    public function testLaBaseDEcouteCoupeeEstRefaiteEtRienNEstPerdu(): void
    {
        // Given Lea qui suit sa salle
        $lea = $this->creerJoueur('Léa');
        $salle = $this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($lea)));
        $code = $this->code($salle);
        $enLea = $this->connecter($lea);
        $this->envoyer($enLea, 'room.join', ['code' => $code, 'seq' => 1], 'c1');
        $this->types($enLea, 2);

        // When PostgreSQL coupe la ligne d'ecoute du serveur, puis qu'un arrivant s'inscrit (sans NOTIFY recu)
        $this->coupureDeLEcoute();
        $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($this->creerJoueur('Bruno')));

        // Then le serveur refait sa ligne et relit tout : Lea voit l'arrivee quand meme
        $arrivee = $this->lire($enLea);
        self::assertSame(['room.event', 2], [$arrivee['type'], $arrivee['seq']]);
    }

    // ------------------------------------------------------------------ aides

    /** @return array{string, string, string} Lea (hote), Bruno (invite) et le code de leur salle (seq 2) */
    private function deuxAmisEnSalle(): array
    {
        $lea = $this->creerJoueur('Léa');
        $bruno = $this->creerJoueur('Bruno');
        $code = $this->code($this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($lea))));
        self::assertSame(200, $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($bruno))->getStatusCode());

        return [$lea, $bruno, $code];
    }

    /** @return array{Authorization: string} */
    private function bearer(string $uuid): array
    {
        return ['Authorization' => 'Bearer '.$uuid];
    }

    private function creerJoueur(string $pseudo): string
    {
        $reponse = $this->appeler('POST', '/api/v1/joueurs', ['pseudo' => $pseudo]);
        self::assertSame(201, $reponse->getStatusCode());
        $id = $this->json($reponse)['id'];
        self::assertIsString($id);

        return $id;
    }

    /** @return array<mixed, mixed> */
    private function tableau(mixed $valeur): array
    {
        self::assertIsArray($valeur);

        return $valeur;
    }

    /** @param array<string, mixed> $salle */
    private function code(array $salle): string
    {
        self::assertIsString($salle['code']);

        return $salle['code'];
    }

    /** @param array<string, mixed> $salle */
    private function idPublic(array $salle, string $pseudo): string
    {
        self::assertIsArray($salle['joueurs']);
        foreach ($salle['joueurs'] as $joueur) {
            if (is_array($joueur) && $pseudo === $joueur['pseudo']) {
                self::assertIsString($joueur['id']);

                return $joueur['id'];
            }
        }
        self::fail('Joueur absent de la salle : '.$pseudo);
    }

    /** Une connexion WebSocket authentifiee comme ce joueur : ticket par REST, hello, welcome. */
    private function connecter(string $uuid): WebsocketConnection
    {
        $ticket = $this->json($this->appeler('POST', '/api/v1/realtime/tickets', null, $this->bearer($uuid)))['ticket'];
        self::assertIsString($ticket);

        $client = $this->clients[] = connect(new WebsocketHandshake('ws://127.0.0.1:'.$this->port.'/ws', ['Origin' => self::ORIGINE]));
        $client->sendText(json_encode(['v' => 1, 'type' => 'hello', 'payload' => ['ticket' => $ticket]], \JSON_THROW_ON_ERROR));
        self::assertSame('welcome', $this->lire($client)['type']);

        return $client;
    }

    /** @param array<string, mixed> $payload */
    private function envoyer(WebsocketConnection $client, string $type, array $payload, string $id): void
    {
        $client->sendText(json_encode(['v' => 1, 'type' => $type, 'id' => $id, 'payload' => [] === $payload ? new \stdClass() : $payload], \JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> le message suivant du serveur, verifie contre son schema */
    private function lire(WebsocketConnection $client): array
    {
        $message = $client->receive(new TimeoutCancellation(3));
        self::assertNotNull($message, 'Le serveur n\'a rien envoye (ou a ferme) alors qu\'un message etait attendu.');

        return SchemasDuProtocole::verifier($message->buffer());
    }

    /** Un message non lu bloque la lecture du client (amphp) et retarde sa fermeture de 3 s : on vide ce qui reste avant de fermer. */
    private function vider(WebsocketConnection $client): void
    {
        try {
            while (null !== $client->receive(new TimeoutCancellation(0.05))) {
            }
        } catch (CancelledException) {
        }
    }

    /** @return array<string, mixed>|null null si rien n'arrive en 300 ms */
    private function lireOuRien(WebsocketConnection $client): ?array
    {
        try {
            $message = $client->receive(new TimeoutCancellation(0.3));
        } catch (CancelledException) {
            return null;
        }

        return null === $message ? null : SchemasDuProtocole::verifier($message->buffer());
    }

    /** @return list<string> les types des $combien messages suivants */
    private function types(WebsocketConnection $client, int $combien): array
    {
        $types = [];
        for ($i = 0; $i < $combien; ++$i) {
            $type = $this->lire($client)['type'];
            self::assertIsString($type);
            $types[] = $type;
        }

        return $types;
    }

    /** Un `NOTIFY` part de sa propre connexion (celle du test est dans une transaction qui ne se valide jamais). */
    private function notifier(string $code): void
    {
        $this->autreConnexion()->prepare('SELECT pg_notify(\'salle\', :code)')->execute(['code' => $code]);
    }

    /** La base ferme la ligne `LISTEN` du serveur (la sienne : nee apres le debut du test). */
    private function coupureDeLEcoute(): void
    {
        $this->autreConnexion()->prepare("SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE pid <> pg_backend_pid() AND backend_start >= :debut AND (query LIKE 'LISTEN salle%' OR query = 'SELECT 1')")->execute(['debut' => $this->debut]);
    }

    private function autreConnexion(): \PDO
    {
        return ConnexionAutonome::ouvrir($this->connexion());
    }

    private function connexion(): Connection
    {
        $connexion = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connexion);

        return $connexion;
    }
}
