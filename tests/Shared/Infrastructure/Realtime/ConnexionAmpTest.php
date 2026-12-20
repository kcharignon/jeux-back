<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Realtime;

use Amp\Websocket\WebsocketClient;
use Amp\Websocket\WebsocketClosedException;
use App\Shared\Application\Realtime\CodeFermeture;
use App\Shared\Application\Realtime\Message;
use App\Shared\Infrastructure\Realtime\ConnexionAmp;
use PHPUnit\Framework\TestCase;

use function Amp\delay;

/** La connexion vue des contextes : elle ne bloque pas, garde l'ordre, et une coupure en cours n'est jamais une erreur. */
final class ConnexionAmpTest extends TestCase
{
    public function testElleExposeLIdentifiantDeLaConnexionEtLeJoueur(): void
    {
        $client = self::createStub(WebsocketClient::class);
        $client->method('getId')->willReturn(42);

        $connexion = new ConnexionAmp($client, 'uuid-lea');

        self::assertSame(42, $connexion->id());
        self::assertSame('uuid-lea', $connexion->joueurId());
    }

    public function testLesMessagesPartentDansLOrdreDesAppels(): void
    {
        // Given un client qui note ce qu'on lui envoie
        $recus = [];
        $client = self::createStub(WebsocketClient::class);
        $client->method('isClosed')->willReturn(false);
        $client->method('sendText')->willReturnCallback(static function (string $texte) use (&$recus): void {
            $recus[] = $texte;
        });
        $connexion = new ConnexionAmp($client, 'uuid-lea');

        // When trois messages sont envoyes d'affilee
        $connexion->envoyer(new Message('pong', [], 'a'));
        $connexion->envoyer(new Message('pong', [], 'b'));
        $connexion->envoyer(new Message('pong', [], 'c'));
        delay(0.01);

        // Then ils partent dans cet ordre, en JSON du protocole
        self::assertSame(['a', 'b', 'c'], array_map(static fn (string $t): mixed => SchemasDuProtocole::verifier($t)['id'] ?? null, $recus));
        self::assertSame('{"v":1,"type":"pong","id":"a","payload":{}}', $recus[0]);
    }

    public function testUneConnexionDejaFermeeIgnoreLesMessages(): void
    {
        $client = self::createMock(WebsocketClient::class);
        $client->method('isClosed')->willReturn(true);
        $client->expects(self::never())->method('sendText');

        (new ConnexionAmp($client, 'uuid-lea'))->envoyer(new Message('pong'));
        delay(0.01);
    }

    public function testUneCoupureEnCoursPendantLEnvoiNEstPasUneErreur(): void
    {
        // Given un client qui se ferme au moment d'ecrire
        $client = self::createStub(WebsocketClient::class);
        $client->method('isClosed')->willReturn(false);
        $client->method('sendText')->willThrowException(new WebsocketClosedException('Client unexpectedly closed', 1006, 'coupure'));

        // When on lui envoie un message : rien ne remonte (la fermeture nettoie)
        (new ConnexionAmp($client, 'uuid-lea'))->envoyer(new Message('pong'));
        delay(0.01);

        // Then le test arrive ici sans exception
        $this->addToAssertionCount(1);
    }

    public function testFermerUtiliseLeCodeEtLaRaisonDuProtocole(): void
    {
        $client = self::createMock(WebsocketClient::class);
        $client->expects(self::once())->method('close')->with(4001, 'TICKET_INVALIDE');

        (new ConnexionAmp($client, 'uuid-lea'))->fermer(CodeFermeture::TicketInvalide);
    }

    public function testFermerUnClientDejaPartiNEstPasUneErreur(): void
    {
        $client = self::createStub(WebsocketClient::class);
        $client->method('close')->willThrowException(new WebsocketClosedException('Client unexpectedly closed', 1006, 'coupure'));

        (new ConnexionAmp($client, 'uuid-lea'))->fermer(CodeFermeture::Silence);

        $this->addToAssertionCount(1);
    }
}
