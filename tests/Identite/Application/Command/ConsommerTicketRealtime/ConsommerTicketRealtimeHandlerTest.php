<?php

declare(strict_types=1);

namespace App\Tests\Identite\Application\Command\ConsommerTicketRealtime;

use App\Identite\Application\Command\ConsommerTicketRealtime\ConsommerTicketRealtimeCommand;
use App\Identite\Application\Command\ConsommerTicketRealtime\ConsommerTicketRealtimeHandler;
use App\Identite\Application\Command\EmettreTicketRealtime\EmettreTicketRealtimeCommand;
use App\Identite\Application\Command\EmettreTicketRealtime\EmettreTicketRealtimeHandler;
use App\Identite\Domain\Exception\JoueurException;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryRepository\TicketRealtimeInMemoryRepository;
use App\Tests\Helper\Secret\ControlledSecretGenerator;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class ConsommerTicketRealtimeHandlerTest extends TestCase
{
    private TicketRealtimeInMemoryRepository $tickets;
    private FrozenClock $horloge;

    protected function setUp(): void
    {
        $this->tickets = new TicketRealtimeInMemoryRepository();
        $this->horloge = new FrozenClock('2026-12-20T12:00:00+00:00');
    }

    public function testUnTicketValideRendSonJoueurUneSeuleFois(): void
    {
        // Given Lea a un ticket
        $ticket = $this->emettre(1);

        // When il est presente, puis une seconde fois
        $joueur = $this->consommer($ticket);

        // Then il rend Lea, et le second essai est refuse (usage unique)
        self::assertSame(ControlledUuidGenerator::identifiant(1), $joueur);
        $this->refuse($ticket);
        self::assertSame(0, $this->tickets->nombre());
    }

    public function testUnTicketExpireEstRefuseEtSupprime(): void
    {
        $ticket = $this->emettre(1);

        // When 30 secondes ont passe (le ticket expire a 12:00:30 pile : exclusif)
        $this->horloge->avancerDe('30 seconds');

        $this->refuse($ticket);
        self::assertSame(0, $this->tickets->nombre(), 'un ticket expire ne sert plus : il est supprime');
    }

    public function testUnTicketJusteAvantSonExpirationEstAccepte(): void
    {
        $ticket = $this->emettre(1);

        $this->horloge->avancerDe('29 seconds');

        self::assertSame(ControlledUuidGenerator::identifiant(1), $this->consommer($ticket));
    }

    public function testUnTicketInconnuOuMalFormeEstRefuseSansEntamerLesAutres(): void
    {
        // Given un ticket valide pour Lea
        $ticket = $this->emettre(1);

        // When on presente un ticket inconnu, vide, trop court, avec un caractere interdit
        foreach ([ControlledSecretGenerator::secret(9), '', 'abc', str_repeat('a', 42).'+'] as $faux) {
            $this->refuse($faux);
        }

        // Then le vrai ticket de Lea marche toujours
        self::assertSame(ControlledUuidGenerator::identifiant(1), $this->consommer($ticket));
    }

    private function emettre(int $joueur): string
    {
        return (new EmettreTicketRealtimeHandler($this->tickets, new ControlledSecretGenerator(ControlledSecretGenerator::secret($joueur)), $this->horloge))(
            new EmettreTicketRealtimeCommand(ControlledUuidGenerator::identifiant($joueur)),
        )->ticket;
    }

    private function consommer(string $ticket): string
    {
        return (new ConsommerTicketRealtimeHandler($this->tickets, $this->horloge))(new ConsommerTicketRealtimeCommand($ticket));
    }

    private function refuse(string $ticket): void
    {
        try {
            $this->consommer($ticket);
            self::fail('NON_AUTHENTIFIE attendu.');
        } catch (JoueurException $exception) {
            self::assertSame('NON_AUTHENTIFIE', $exception->codeErreur());
        }
    }
}
