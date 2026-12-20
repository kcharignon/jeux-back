<?php

declare(strict_types=1);

namespace App\Tests\Identite\Application\Command\EmettreTicketRealtime;

use App\Identite\Application\Command\EmettreTicketRealtime\EmettreTicketRealtimeCommand;
use App\Identite\Application\Command\EmettreTicketRealtime\EmettreTicketRealtimeHandler;
use App\Identite\Domain\Model\JoueurId;
use App\Identite\Domain\Model\TicketRealtime;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryRepository\TicketRealtimeInMemoryRepository;
use App\Tests\Helper\Secret\ControlledSecretGenerator;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class EmettreTicketRealtimeHandlerTest extends TestCase
{
    public function testRendLeSecretUneFoisEtNeGardeQueSonEmpreinte(): void
    {
        // Given un generateur qui rend un secret connu
        $tickets = new TicketRealtimeInMemoryRepository();
        $secret = ControlledSecretGenerator::secret(1);

        // When le joueur demande un ticket
        $emis = (new EmettreTicketRealtimeHandler($tickets, new ControlledSecretGenerator($secret), new FrozenClock('2026-12-20T12:00:00+00:00')))(
            new EmettreTicketRealtimeCommand(ControlledUuidGenerator::identifiant(1)),
        );

        // Then la reponse porte le secret et sa duree ; la base ne garde que l'empreinte
        self::assertSame($secret, $emis->ticket);
        self::assertSame(30, $emis->expireDans);
        self::assertSame([TicketRealtime::empreinteDe($secret)], $tickets->empreintes());
        self::assertNotContains($secret, $tickets->empreintes());
    }

    public function testChaqueDemandeEmetUnTicketDifferentEtLesAnciensRestentValables(): void
    {
        $tickets = new TicketRealtimeInMemoryRepository();
        $handler = new EmettreTicketRealtimeHandler($tickets, new ControlledSecretGenerator(ControlledSecretGenerator::secret(1), ControlledSecretGenerator::secret(2)), new FrozenClock());

        $premier = $handler(new EmettreTicketRealtimeCommand(ControlledUuidGenerator::identifiant(1)));
        $second = $handler(new EmettreTicketRealtimeCommand(ControlledUuidGenerator::identifiant(1)));

        self::assertNotSame($premier->ticket, $second->ticket);
        self::assertSame(2, $tickets->nombre());
        self::assertEquals(JoueurId::depuis(ControlledUuidGenerator::identifiant(1)), $tickets->consommer(TicketRealtime::empreinteDe($premier->ticket), new \DateTimeImmutable('2026-12-20T12:00:00+00:00')));
    }
}
