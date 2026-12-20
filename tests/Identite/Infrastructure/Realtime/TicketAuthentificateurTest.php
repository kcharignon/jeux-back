<?php

declare(strict_types=1);

namespace App\Tests\Identite\Infrastructure\Realtime;

use App\Identite\Application\Command\ConsommerTicketRealtime\ConsommerTicketRealtimeCommand;
use App\Identite\Application\Command\ProlongerJoueur\ProlongerJoueurCommand;
use App\Identite\Domain\Exception\JoueurException;
use App\Identite\Infrastructure\Realtime\TicketAuthentificateur;
use App\Tests\Helper\Bus\SpyCommandBus;
use PHPUnit\Framework\TestCase;

final class TicketAuthentificateurTest extends TestCase
{
    public function testUnTicketValideRendLeJoueurEtComptePourUneActivite(): void
    {
        // Given un bus qui consomme le ticket et rend le joueur
        $bus = new SpyCommandBus();
        $bus->repondre('uuid-lea');

        // When on authentifie
        $joueur = (new TicketAuthentificateur($bus))->authentifier('un-ticket');

        // Then le joueur est rendu, le ticket a ete consomme puis la vie du joueur prolongee
        self::assertSame('uuid-lea', $joueur);
        self::assertEquals([new ConsommerTicketRealtimeCommand('un-ticket'), new ProlongerJoueurCommand('uuid-lea')], $bus->commandes());
    }

    public function testUnTicketRefuseNeDonneRienEtNeProlongePersonne(): void
    {
        $bus = new SpyCommandBus();
        $bus->echouer(JoueurException::inconnu());

        self::assertNull((new TicketAuthentificateur($bus))->authentifier('un-ticket'));
        self::assertCount(1, $bus->commandes());
    }

    public function testUneReponseInattendueEstUnRefus(): void
    {
        $bus = new SpyCommandBus(); // rend null

        self::assertNull((new TicketAuthentificateur($bus))->authentifier('un-ticket'));
        self::assertCount(1, $bus->commandes());
    }

    public function testSignalerUneActiviteProlongeLeJoueur(): void
    {
        $bus = new SpyCommandBus();

        (new TicketAuthentificateur($bus))->signalerActivite('uuid-lea');

        self::assertEquals([new ProlongerJoueurCommand('uuid-lea')], $bus->commandes());
    }
}
