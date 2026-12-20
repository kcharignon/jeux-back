<?php

declare(strict_types=1);

namespace App\Tests\Identite\Infrastructure\Http\Api\EmettreTicketRealtime;

use App\Identite\Application\Command\EmettreTicketRealtime\EmettreTicketRealtimeCommand;
use App\Identite\Application\Command\EmettreTicketRealtime\TicketEmisDTO;
use App\Identite\Infrastructure\Http\Api\EmettreTicketRealtime\EmettreTicketRealtimeApiController;
use App\Shared\Infrastructure\Http\JoueurAuthentifie;
use App\Tests\Helper\Bus\SpyCommandBus;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class EmettreTicketRealtimeApiControllerTest extends TestCase
{
    public function testPoseLaCommandePourLeJoueurDuJetonEtRend201AvecLeTicketSeul(): void
    {
        // Given un joueur courant et un ticket programme
        $id = ControlledUuidGenerator::identifiant(1);
        $commandes = new SpyCommandBus();
        $commandes->repondre(new TicketEmisDTO('TICKET', 30));

        // When il demande un ticket
        $reponse = (new EmettreTicketRealtimeApiController($commandes))(new JoueurAuthentifie($id, 'Léa'));

        // Then la commande porte son identifiant ; 201 avec seulement `ticket` et `expireDans`, jamais son uuid
        self::assertEquals([new EmettreTicketRealtimeCommand($id)], $commandes->commandes());
        self::assertSame(201, $reponse->getStatusCode());
        self::assertSame('{"ticket":"TICKET","expireDans":30}', $reponse->getContent());
        self::assertStringNotContainsString($id, $reponse->getContent());
    }
}
