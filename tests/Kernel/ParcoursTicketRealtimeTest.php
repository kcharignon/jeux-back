<?php

declare(strict_types=1);

namespace App\Tests\Kernel;

use App\Identite\Application\Command\ConsommerTicketRealtime\ConsommerTicketRealtimeCommand;
use App\Identite\Domain\Exception\JoueurException;
use App\Shared\Infrastructure\Bus\MessengerCommandBus;
use App\Tests\Helper\Base\ApiTestCase;
use App\Tests\Helper\Clock\FrozenClock;

/** Bout en bout (JB-007) : de la requete authentifiee a la consommation du ticket par le serveur temps reel. */
final class ParcoursTicketRealtimeTest extends ApiTestCase
{
    public function testUnTicketSEmetParRestEtSeConsommeUneFoisParLeTempsReel(): void
    {
        // Given Lea, joueur connue
        $lea = $this->creerJoueur('Léa');

        // When elle demande un ticket
        $reponse = $this->appeler('POST', '/api/v1/realtime/tickets', null, ['Authorization' => 'Bearer '.$lea]);

        // Then 201, sans cache, deux cles, un secret de 43 caracteres base64url et son uuid nulle part
        self::assertSame(201, $reponse->getStatusCode());
        self::assertStringContainsString('no-store', (string) $reponse->headers->get('Cache-Control'));
        $corps = $this->json($reponse);
        self::assertSame(['ticket', 'expireDans'], array_keys($corps));
        self::assertSame(30, $corps['expireDans']);
        self::assertIsString($corps['ticket']);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $corps['ticket']);
        self::assertStringNotContainsString($lea, (string) $reponse->getContent());

        // Et le serveur temps reel peut le consommer une fois : il rend Lea ; la seconde fois est refusee
        self::assertSame($lea, $this->bus()->dispatch(new ConsommerTicketRealtimeCommand($corps['ticket'])));
        $this->expectException(JoueurException::class);
        $this->bus()->dispatch(new ConsommerTicketRealtimeCommand($corps['ticket']));
    }

    public function testUnTicketExpireApres30Secondes(): void
    {
        $lea = $this->creerJoueur('Léa');
        $ticket = $this->json($this->appeler('POST', '/api/v1/realtime/tickets', null, ['Authorization' => 'Bearer '.$lea]))['ticket'];
        self::assertIsString($ticket);

        $horloge = self::getContainer()->get(FrozenClock::class);
        self::assertInstanceOf(FrozenClock::class, $horloge);
        $horloge->avancerDe('31 seconds');

        $this->expectException(JoueurException::class);
        $this->bus()->dispatch(new ConsommerTicketRealtimeCommand($ticket));
    }

    public function testSansJoueurLaRouteEstRefusee(): void
    {
        $reponse = $this->appeler('POST', '/api/v1/realtime/tickets');

        self::assertSame(401, $reponse->getStatusCode());
    }

    public function testLeNombreDeTicketsParMinuteEstPlafonne(): void
    {
        // Given Lea
        $lea = $this->creerJoueur('Léa');

        // When elle demande 20 tickets en une minute, puis un de plus
        for ($i = 0; $i < 20; ++$i) {
            self::assertSame(201, $this->appeler('POST', '/api/v1/realtime/tickets', null, ['Authorization' => 'Bearer '.$lea])->getStatusCode());
        }
        $refus = $this->appeler('POST', '/api/v1/realtime/tickets', null, ['Authorization' => 'Bearer '.$lea]);

        // Then le 21e est refuse avec un Retry-After
        self::assertSame(429, $refus->getStatusCode());
        self::assertSame('{"error":{"message":"TROP_DE_REQUETES"}}', $refus->getContent());
        self::assertGreaterThanOrEqual(1, (int) $refus->headers->get('Retry-After'));
    }

    private function creerJoueur(string $pseudo): string
    {
        $reponse = $this->appeler('POST', '/api/v1/joueurs', ['pseudo' => $pseudo]);
        self::assertSame(201, $reponse->getStatusCode());
        $id = $this->json($reponse)['id'];
        self::assertIsString($id);

        return $id;
    }

    private function bus(): MessengerCommandBus
    {
        $bus = self::getContainer()->get(MessengerCommandBus::class);
        self::assertInstanceOf(MessengerCommandBus::class, $bus);

        return $bus;
    }
}
