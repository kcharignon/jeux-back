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
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Shared\Infrastructure\Realtime\SchemasDuProtocole;
use Doctrine\DBAL\Connection;

use function Amp\async;
use function Amp\delay;
use function Amp\Websocket\Client\connect;

/**
 * Bout en bout d'une partie de « Dessine des mots » en direct (JB-017) : le vrai serveur WebSocket dans ce processus, le vrai
 * noyau, trois vrais clients. Les joueurs, la salle et le lancement viennent de l'API REST ; chaque message du serveur est
 * rejoue contre son schema. L'horloge est celle des tests (figee) : on l'avance pour faire tomber les echeances, que le serveur
 * constate lui-meme. Le `NOTIFY` part d'une autre connexion (celle du test est dans une transaction qui ne se valide jamais).
 */
final class PartieEnDirectTest extends ApiTestCase
{
    private const ORIGINE = 'http://localhost:18173';

    private ServeurTempsReel $serveur;
    /** @var Future<mixed> */
    private Future $fin;
    private int $port;
    /** @var list<WebsocketConnection> */
    private array $clients = [];
    /** @var array<int, list<array<string, mixed>>> tout ce que chaque client a recu, par identifiant d'objet */
    private array $recus = [];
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

    public function testUnePartieDeBoutEnBoutSansQueLeMotFuiteAvantLaRevelation(): void
    {
        // Given trois amis dans une salle, la partie lancee par l'hote, tous connectes et qui la suivent
        [$joueurs, $ids, $partieId] = $this->unePartieATrois();
        [$dessinateur, $bruno, $chloe] = $this->repartir($joueurs, $ids, $partieId);
        $mots = $this->motsProposes($partieId);
        $mot = $mots[1];
        $enDessinateur = $this->connecter($dessinateur['uuid']);
        $enBruno = $this->connecter($bruno['uuid']);
        $enChloe = $this->connecter($chloe['uuid']);
        foreach ([$enDessinateur, $enBruno, $enChloe] as $client) {
            $this->envoyer($client, 'game.join', ['partieId' => $partieId], 'j1');
            self::assertSame(['game.snapshot', 'ack'], $this->types($client, 2));
        }
        $vueDuDessinateur = $this->vue($this->dernier($enDessinateur, 'game.snapshot'));
        self::assertSame(['dessinateur', 'choix', $mots], [$vueDuDessinateur['role'], $vueDuDessinateur['phase'], $vueDuDessinateur['propositions']]);
        foreach ([$enBruno, $enChloe] as $client) {
            $vue = $this->vue($this->dernier($client, 'game.snapshot'));
            self::assertSame(['devineur', null, null], [$vue['role'], $vue['propositions'], $vue['mot']], 'un devineur ne voit ni les propositions ni le mot');
        }

        // When le dessinateur choisit un mot
        $this->envoyer($enDessinateur, 'game.action', ['partieId' => $partieId, 'type' => 'choisir_mot', 'donnees' => ['mot' => $mot]], 'a1');
        self::assertSame(['ack'], $this->types($enDessinateur, 1));
        $this->notifier($partieId);

        // Then chacun a SA vue : le mot pour le dessinateur seul, la forme du mot pour les autres, 30 s au compteur
        $snapshot = $this->lire($enDessinateur);
        self::assertSame('game.snapshot', $snapshot['type']);
        $vue = $this->vue($snapshot);
        self::assertSame(['dessin', $mot], [$vue['phase'], $vue['mot']]);
        self::assertSame(30000, $this->entier($vue['echeanceMs']) - $this->entier($this->tableau($snapshot['payload'])['heureServeurMs']));
        $attendu = (string) preg_replace('/[^-]/u', '_', $mot);
        foreach ([$enBruno, $enChloe] as $client) {
            $vue = $this->vue($this->lire($client));
            self::assertSame(['dessin', null, $attendu], [$vue['phase'], $vue['mot'], $vue['indice']]);
        }

        // When le dessinateur trace, les autres voient le trait en direct (sans nouvelle vue)
        $trait = ['op' => 'trait', 'id' => 1, 'couleur' => 4, 'epaisseur' => 1, 'points' => [[10, 10], [60, 60]], 'fin' => true];
        $this->envoyer($enDessinateur, 'game.action', ['partieId' => $partieId, 'type' => 'dessiner', 'donnees' => $trait], 'a2');
        self::assertSame(['ack'], $this->types($enDessinateur, 1));
        $this->notifier($partieId);
        foreach ([$enDessinateur, $enBruno, $enChloe] as $client) {
            $evenement = $this->lire($client);
            self::assertSame('game.event', $evenement['type']);
            // (le journal est en jsonb : l'ordre des cles n'est pas celui de l'ecriture)
            self::assertEquals(['dessin.action', ['index' => 0, 'action' => $trait]], [$this->tableau($evenement['payload'])['nom'], $this->tableau($evenement['payload'])['donnees']]);
        }

        // When Bruno se trompe : lui seul voit sa tentative, les autres ne voient ni son texte ni son echec
        $this->envoyer($enBruno, 'game.action', ['partieId' => $partieId, 'type' => 'deviner', 'donnees' => ['texte' => 'zzzzzz']], 'a3');
        self::assertSame(['ack'], $this->types($enBruno, 1));
        $this->notifier($partieId);
        self::assertSame(['game.event', 'game.snapshot'], $this->types($enBruno, 2));
        $vue = $this->vue($this->dernier($enBruno, 'game.snapshot'));
        self::assertSame([['texte' => 'zzzzzz', 'trouve' => false]], $vue['mesTentatives']);
        foreach ([$enDessinateur, $enChloe] as $client) {
            self::assertSame(['game.snapshot'], $this->types($client, 1));
            self::assertSame([], $this->vue($this->dernier($client, 'game.snapshot'))['mesTentatives']);
        }

        // When Bruno trouve : tout le monde apprend QUI a trouve, personne ne voit le mot
        $this->envoyer($enBruno, 'game.action', ['partieId' => $partieId, 'type' => 'deviner', 'donnees' => ['texte' => $mot]], 'a4');
        self::assertSame(['ack'], $this->types($enBruno, 1));
        $this->notifier($partieId);
        self::assertSame(['game.event', 'game.event', 'game.snapshot'], $this->types($enBruno, 3));
        foreach ([$enDessinateur, $enChloe] as $client) {
            self::assertSame(['game.event', 'game.snapshot'], $this->types($client, 2));
            $evenement = $this->tableau($this->recusDe($client)[count($this->recusDe($client)) - 2]['payload']);
            self::assertSame(['joueur.a_trouve', ['joueur' => $bruno['id']]], [$evenement['nom'], $evenement['donnees']]);
        }
        $vue = $this->vue($this->dernier($enChloe, 'game.snapshot'));
        self::assertSame([$bruno['id'] => true, $chloe['id'] => false], $this->aTrouve($vue, [$bruno['id'], $chloe['id']]));
        self::assertNull($vue['mot']);

        // Then rien de ce que Chloe a recu jusqu'ici ne contient le mot (ni les deux autres mots proposes)
        self::assertSame([], $this->fuites($this->recusDe($enChloe), $mots), 'Un secret est sorti vers un devineur.');

        // When le temps de dessin est ecoule : le SERVEUR le constate (aucun client ne le dit)
        $this->avancer('30 seconds');
        $this->notifier($partieId);
        $vue = $this->vue($this->lire($enChloe));

        // Then c'est la revelation : le mot est connu de tous, avec les points de la manche
        self::assertSame(['revelation', $mot], [$vue['phase'], $vue['mot']]);
        $points = $this->tableau($vue['points']);
        self::assertSame(100, $points[$bruno['id']]);
        self::assertSame(50, $points[$dessinateur['id']]);
        self::assertSame(0, $points[$chloe['id']] ?? 0);
        $vueDeBruno = $this->vue($this->lire($enBruno));
        self::assertSame(['revelation', $mot], [$vueDeBruno['phase'], $vueDeBruno['mot']]);

        // When Chloe perd sa connexion puis revient avec un nouveau ticket
        $enChloe->close();
        $retour = $this->connecter($chloe['uuid']);
        $this->envoyer($retour, 'game.join', ['partieId' => $partieId], 'j2');

        // Then elle recoit la vue entiere, le dessin deja fait (une action) puis l'accuse : rien n'est perdu
        self::assertSame(['game.snapshot', 'game.dessin', 'ack'], $this->types($retour, 3));
        $recus = $this->recusDe($retour);
        self::assertSame(1, $this->vue($recus[0])['dessinCompte']);
        self::assertEquals([0, [$trait]], [$this->tableau($recus[1]['payload'])['depuis'], $this->tableau($recus[1]['payload'])['actions']]);
        self::assertSame($mot, $this->vue($recus[0])['mot']);
    }

    public function testLesRefusDesReglesRevientEnErreurAvecLIdDeLAction(): void
    {
        // Given une partie a trois ; Chloe la suit, Dora (hors de la salle) non
        [$joueurs, $ids, $partieId] = $this->unePartieATrois();
        [, , $chloe] = $this->repartir($joueurs, $ids, $partieId);
        $enChloe = $this->connecter($chloe['uuid']);
        $dora = $this->creerJoueur('Dora');
        $enDora = $this->connecter($dora);

        // When Chloe agit sans avoir suivi la partie
        $this->envoyer($enChloe, 'game.action', ['partieId' => $partieId, 'type' => 'deviner', 'donnees' => ['texte' => 'x']], 'a0');
        // Then refus : il faut d'abord la suivre
        self::assertSame(['error', 'a0', ['code' => 'PARTIE_INTROUVABLE']], $this->erreur($enChloe));

        // When Dora, qui n'est pas dans la salle, veut la suivre
        $this->envoyer($enDora, 'game.join', ['partieId' => $partieId], 'j0');
        self::assertSame(['error', 'j0', ['code' => 'PARTIE_INTROUVABLE']], $this->erreur($enDora));

        // When Chloe la suit puis choisit un mot alors qu'elle n'est pas dessinatrice
        $this->envoyer($enChloe, 'game.join', ['partieId' => $partieId], 'j1');
        self::assertSame(['game.snapshot', 'ack'], $this->types($enChloe, 2));
        $mot = $this->motsProposes($partieId)[0];
        $this->envoyer($enChloe, 'game.action', ['partieId' => $partieId, 'type' => 'choisir_mot', 'donnees' => ['mot' => $mot]], 'a1');
        // Then les regles refusent
        self::assertSame(['error', 'a1', ['code' => 'ACTION_ILLEGALE']], $this->erreur($enChloe));

        // When elle envoie une action qui n'est pas dans le contrat (texte manquant)
        $this->envoyer($enChloe, 'game.action', ['partieId' => $partieId, 'type' => 'deviner', 'donnees' => new \stdClass()], 'a2');
        // Then le message est refuse avant meme les regles, et la connexion vit toujours
        self::assertSame(['error', 'a2', ['code' => 'REQUETE_INVALIDE']], $this->erreur($enChloe));
        $this->envoyer($enChloe, 'ping', [], 'p1');
        self::assertSame('pong', $this->lire($enChloe)['type']);
    }

    public function testLeTempsEcouleEstConstateParLeServeurMemeSansPersonneDeConnecte(): void
    {
        // Given une partie lancee, un seul joueur connecte (Chloe, qui devine)
        [$joueurs, $ids, $partieId] = $this->unePartieATrois();
        [$dessinateur, , $chloe] = $this->repartir($joueurs, $ids, $partieId);
        $enChloe = $this->connecter($chloe['uuid']);
        $this->envoyer($enChloe, 'game.join', ['partieId' => $partieId], 'j1');
        self::assertSame(['game.snapshot', 'ack'], $this->types($enChloe, 2));

        // When les 15 s du choix passent sans que le dessinateur ne fasse rien
        $this->avancer('15 seconds');
        $this->notifier($partieId);

        // Then le serveur prend un mot d'office : la manche passe au dessin, sans que Chloe ne voie le mot
        $vue = $this->vue($this->lire($enChloe));
        self::assertSame(['dessin', null], [$vue['phase'], $vue['mot']]);
        self::assertSame($dessinateur['id'], $vue['dessinateur']);

        // When le dessin passe (30 s), puis la revelation (6 s) : une seconde manche s'ouvre avec un autre dessinateur
        $this->avancer('30 seconds');
        $this->notifier($partieId);
        $vue = $this->vue($this->lire($enChloe));
        self::assertSame('revelation', $vue['phase']);
        $this->avancer('6 seconds');
        $this->notifier($partieId);
        $vue = $this->vue($this->lire($enChloe));
        self::assertSame([2, 'choix'], [$vue['manche'], $vue['phase']]);
        self::assertNotSame($dessinateur['id'], $vue['dessinateur']);
    }

    public function testLaBaseDEcouteCoupeeEstRefaiteEtRienNEstPerdu(): void
    {
        // Given Chloe qui suit sa partie
        [$joueurs, $ids, $partieId] = $this->unePartieATrois();
        [, , $chloe] = $this->repartir($joueurs, $ids, $partieId);
        $enChloe = $this->connecter($chloe['uuid']);
        $this->envoyer($enChloe, 'game.join', ['partieId' => $partieId], 'j1');
        self::assertSame(['game.snapshot', 'ack'], $this->types($enChloe, 2));

        // When la partie avance sans qu'aucun NOTIFY ne parte (le serveur constate l'echeance), puis que PostgreSQL coupe ses lignes d'ecoute
        $this->avancer('15 seconds');
        $this->coupureDeLEcoute();

        // Then le serveur refait sa ligne et relit tout : Chloe voit le changement de phase quand meme
        $vue = $this->vue($this->lire($enChloe));
        self::assertSame('dessin', $vue['phase']);
    }

    // ------------------------------------------------------------------ aides

    /**
     * @return array{array<string, string>, array<string, string>, string} les uuid par pseudo, les identifiants publics par pseudo,
     *                                                                     la partie
     */
    private function unePartieATrois(): array
    {
        $uuids = ['Alice' => $this->creerJoueur('Alice'), 'Bruno' => $this->creerJoueur('Bruno'), 'Chloe' => $this->creerJoueur('Chloe')];
        $salle = $this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($uuids['Alice'])));
        $code = $salle['code'];
        self::assertIsString($code);
        foreach (['Bruno', 'Chloe'] as $pseudo) {
            self::assertSame(200, $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($uuids[$pseudo]))->getStatusCode());
        }
        $lancement = $this->json($this->appeler('POST', '/api/v1/salles/'.$code.'/parties', ['jeu' => 'dessine-des-mots'], $this->bearer($uuids['Alice'])));
        $partie = $this->tableau($lancement['partie']);
        $partieId = $partie['id'];
        self::assertIsString($partieId);

        $ids = [];
        foreach ($this->tableau($this->json($this->appeler('GET', '/api/v1/salles/'.$code, null, $this->bearer($uuids['Alice'])))['joueurs']) as $joueur) {
            $joueur = $this->tableau($joueur);
            self::assertIsString($joueur['pseudo']);
            self::assertIsString($joueur['id']);
            $ids[$joueur['pseudo']] = $joueur['id'];
        }

        return [$uuids, $ids, $partieId];
    }

    /**
     * @param array<string, string> $uuids
     * @param array<string, string> $ids
     *
     * @return array{array{uuid: string, id: string}, array{uuid: string, id: string}, array{uuid: string, id: string}} le dessinateur de la
     *                                                                                                                  premiere manche, puis Bruno et Chloe (ou, si Bruno dessine, l'autre ami)
     */
    private function repartir(array $uuids, array $ids, string $partieId): array
    {
        $etat = $this->etat($partieId);
        $dessinateur = $etat['dessinateur'];
        $pseudoDuDessinateur = array_search($dessinateur, $ids, true);
        self::assertIsString($pseudoDuDessinateur);
        $autres = array_values(array_filter(array_keys($ids), static fn (string $pseudo): bool => $pseudo !== $pseudoDuDessinateur));
        $joueur = static fn (string $pseudo): array => ['uuid' => $uuids[$pseudo], 'id' => $ids[$pseudo]];

        return [$joueur($pseudoDuDessinateur), $joueur($autres[0]), $joueur($autres[1])];
    }

    /** @return array<string, mixed> l'etat complet de la partie, lu en base (le secret reste cote serveur) */
    private function etat(string $partieId): array
    {
        $etat = $this->connexion()->fetchOne('SELECT etat::text FROM partie WHERE id = :id', ['id' => $partieId]);
        self::assertIsString($etat);
        $decode = json_decode($etat, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decode);

        /** @var array<string, mixed> $decode */
        return $decode;
    }

    /** @return list<string> */
    private function motsProposes(string $partieId): array
    {
        $propositions = $this->etat($partieId)['propositions'];
        self::assertIsArray($propositions);
        self::assertCount(3, $propositions);
        $mots = [];
        foreach ($propositions as $proposition) {
            self::assertIsString($proposition);
            $mots[] = $proposition;
        }

        return $mots;
    }

    private function avancer(string $duree): void
    {
        $horloge = self::getContainer()->get(FrozenClock::class);
        self::assertInstanceOf(FrozenClock::class, $horloge);
        $horloge->avancerDe($duree);
        delay(0.6); // le serveur sonde les echeances 4 fois par seconde
    }

    /** @return array{string, ?string, array<string, mixed>} */
    private function erreur(WebsocketConnection $client): array
    {
        $message = $this->lire($client);
        self::assertSame('error', $message['type']);

        /** @var array<string, mixed> $payload */
        $payload = $this->tableau($message['payload']);
        $id = $message['id'] ?? null;

        return ['error', is_string($id) ? $id : null, $payload];
    }

    /**
     * @param array<string, mixed> $vue
     * @param list<string>         $membres
     *
     * @return array<string, bool>
     */
    private function aTrouve(array $vue, array $membres): array
    {
        $trouve = [];
        foreach ($this->tableau($vue['joueurs']) as $joueur) {
            $joueur = $this->tableau($joueur);
            if (is_string($joueur['id']) && in_array($joueur['id'], $membres, true)) {
                $trouve[$joueur['id']] = true === $joueur['aTrouve'];
            }
        }

        return $trouve;
    }

    /**
     * @param list<array<string, mixed>> $messages
     * @param list<string>               $secrets
     *
     * @return list<string> les secrets qu'on retrouve, tels quels, dans une valeur de ces messages
     */
    private function fuites(array $messages, array $secrets): array
    {
        $trouves = [];
        $parcourir = static function (mixed $valeur) use (&$parcourir, $secrets, &$trouves): void {
            if (is_array($valeur)) {
                foreach ($valeur as $element) {
                    $parcourir($element);
                }
            } elseif (is_string($valeur) && in_array(mb_strtolower($valeur), array_map('mb_strtolower', $secrets), true)) {
                $trouves[] = $valeur;
            }
        };
        foreach ($messages as $message) {
            $parcourir($message);
        }

        return $trouves;
    }

    /**
     * @param array<string, mixed> $snapshot
     *
     * @return array<string, mixed> la vue d'un `game.snapshot`
     */
    private function vue(array $snapshot): array
    {
        self::assertSame('game.snapshot', $snapshot['type']);
        $vue = $this->tableau($this->tableau($snapshot['payload'])['vue']);

        /** @var array<string, mixed> $vue */
        return $vue;
    }

    /** @return array<string, mixed> le dernier message de ce type recu par ce client */
    private function dernier(WebsocketConnection $client, string $type): array
    {
        foreach (array_reverse($this->recusDe($client)) as $message) {
            if ($type === $message['type']) {
                return $message;
            }
        }
        self::fail('Aucun message '.$type.' recu.');
    }

    /** @return list<array<string, mixed>> */
    private function recusDe(WebsocketConnection $client): array
    {
        return $this->recus[spl_object_id($client)] ?? [];
    }

    private function entier(mixed $valeur): int
    {
        self::assertIsInt($valeur);

        return $valeur;
    }

    /** @return array<mixed, mixed> */
    private function tableau(mixed $valeur): array
    {
        self::assertIsArray($valeur);

        return $valeur;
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

    /** Une connexion WebSocket authentifiee comme ce joueur : ticket par REST, hello, welcome. */
    private function connecter(string $uuid): WebsocketConnection
    {
        $ticket = $this->json($this->appeler('POST', '/api/v1/realtime/tickets', null, $this->bearer($uuid)))['ticket'];
        self::assertIsString($ticket);

        $client = $this->clients[] = connect(new WebsocketHandshake('ws://127.0.0.1:'.$this->port.'/ws', ['Origin' => self::ORIGINE]));
        $client->sendText(json_encode(['v' => 1, 'type' => 'hello', 'payload' => ['ticket' => $ticket]], \JSON_THROW_ON_ERROR));
        self::assertSame('welcome', $this->lire($client)['type']);
        $this->recus[spl_object_id($client)] = [];

        return $client;
    }

    /** @param array<string, mixed> $payload */
    private function envoyer(WebsocketConnection $client, string $type, array $payload, string $id): void
    {
        $client->sendText(json_encode(['v' => 1, 'type' => $type, 'id' => $id, 'payload' => [] === $payload ? new \stdClass() : $payload], \JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> le message suivant du serveur, verifie contre son schema et garde pour les recherches de fuite */
    private function lire(WebsocketConnection $client): array
    {
        $message = $client->receive(new TimeoutCancellation(3));
        self::assertNotNull($message, 'Le serveur n\'a rien envoye (ou a ferme) alors qu\'un message etait attendu.');
        $decode = SchemasDuProtocole::verifier($message->buffer());
        $this->recus[spl_object_id($client)][] = $decode;

        return $decode;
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

    /** Un message non lu bloque la lecture du client (amphp) et retarde sa fermeture de 3 s : on vide ce qui reste avant de fermer. */
    private function vider(WebsocketConnection $client): void
    {
        try {
            while (null !== $client->receive(new TimeoutCancellation(0.05))) {
            }
        } catch (CancelledException) {
        }
    }

    /** Un `NOTIFY` part de sa propre connexion (celle du test est dans une transaction qui ne se valide jamais). */
    private function notifier(string $partieId): void
    {
        ConnexionAutonome::ouvrir($this->connexion())->prepare('SELECT pg_notify(\'partie\', :id)')->execute(['id' => $partieId]);
        delay(0.3); // le serveur regroupe les notifications sur 100 ms
    }

    /** La base ferme les lignes d'ecoute du serveur (les siennes : nees apres le debut du test). */
    private function coupureDeLEcoute(): void
    {
        ConnexionAutonome::ouvrir($this->connexion())->prepare("SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE pid <> pg_backend_pid() AND backend_start >= :debut AND (query LIKE 'LISTEN %' OR query = 'SELECT 1')")->execute(['debut' => $this->debut]);
    }

    private function connexion(): Connection
    {
        $connexion = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connexion);

        return $connexion;
    }
}
