<?php

declare(strict_types=1);

namespace App\Tests\Identite\OutputAdapter;

use App\Identite\Domain\Model\JoueurId;
use App\Identite\Domain\Model\TicketRealtime;
use App\Identite\Infrastructure\Purge\TicketsRealtimeExpiresPurgeur;
use App\Identite\Infrastructure\Repository\JoueurPostgreSQLRepository;
use App\Identite\Infrastructure\Repository\TicketRealtimePostgreSQLRepository;
use App\Shared\Infrastructure\Persistance\Colonne;
use App\Tests\Helper\Base\DatabaseTestCase;
use App\Tests\Helper\Builder\JoueurBuilder;
use App\Tests\Helper\Secret\ControlledSecretGenerator;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;

final class TicketRealtimePostgreSQLRepositoryTest extends DatabaseTestCase
{
    private const MIDI = '2026-12-20T12:00:00+00:00';

    public function testUnTicketSeConsommeUneSeuleFoisEtRendSonJoueur(): void
    {
        // Given un joueur et un ticket emis a midi
        $this->unJoueur(1);
        $repository = new TicketRealtimePostgreSQLRepository($this->connexion());
        $secret = ControlledSecretGenerator::secret(1);
        $repository->enregistrer(TicketRealtime::emettre($secret, JoueurId::depuis(ControlledUuidGenerator::identifiant(1)), new \DateTimeImmutable(self::MIDI)));

        // When il est presente deux fois a midi et 10 s
        $maintenant = new \DateTimeImmutable('2026-12-20T12:00:10+00:00');
        $premier = $repository->consommer(TicketRealtime::empreinteDe($secret), $maintenant);
        $second = $repository->consommer(TicketRealtime::empreinteDe($secret), $maintenant);

        // Then le premier rend le joueur, le second rien : il n'existe plus
        self::assertSame(ControlledUuidGenerator::identifiant(1), $premier?->valeur());
        self::assertNull($second);
        self::assertSame(0, $this->compter('ticket_realtime'));
    }

    public function testLaBaseNeGardeQueLEmpreinteJamaisLeSecret(): void
    {
        $this->unJoueur(1);
        $secret = ControlledSecretGenerator::secret(1);

        (new TicketRealtimePostgreSQLRepository($this->connexion()))->enregistrer(TicketRealtime::emettre($secret, JoueurId::depuis(ControlledUuidGenerator::identifiant(1)), new \DateTimeImmutable(self::MIDI)));

        self::assertSame(hash('sha256', $secret), $this->connexion()->fetchOne('SELECT empreinte FROM ticket_realtime'));
        self::assertSame(0, Colonne::entier($this->connexion()->fetchOne('SELECT count(*) FROM ticket_realtime WHERE empreinte = :s', ['s' => $secret])));
    }

    public function testUnTicketExpireEstRefuseEtSupprime(): void
    {
        $this->unJoueur(1);
        $repository = new TicketRealtimePostgreSQLRepository($this->connexion());
        $secret = ControlledSecretGenerator::secret(1);
        $repository->enregistrer(TicketRealtime::emettre($secret, JoueurId::depuis(ControlledUuidGenerator::identifiant(1)), new \DateTimeImmutable(self::MIDI)));

        // Quand il est presente a midi et 30 s pile (expiration exclusive) : refuse, et il ne sert plus
        self::assertNull($repository->consommer(TicketRealtime::empreinteDe($secret), new \DateTimeImmutable('2026-12-20T12:00:30+00:00')));
        self::assertSame(0, $this->compter('ticket_realtime'));
    }

    public function testLesTicketsDUnJoueurPartentAvecLui(): void
    {
        $this->unJoueur(1);
        (new TicketRealtimePostgreSQLRepository($this->connexion()))->enregistrer(TicketRealtime::emettre(ControlledSecretGenerator::secret(1), JoueurId::depuis(ControlledUuidGenerator::identifiant(1)), new \DateTimeImmutable(self::MIDI)));

        $this->connexion()->executeStatement('DELETE FROM joueur WHERE id = :id', ['id' => ControlledUuidGenerator::identifiant(1)]);

        self::assertSame(0, $this->compter('ticket_realtime'));
    }

    public function testLaPurgeNeSupprimeQueLesTicketsExpires(): void
    {
        // Given deux tickets : un emis a 11:59 (expire a 11:59:30), un a midi (expire a 12:00:30)
        $this->unJoueur(1);
        $repository = new TicketRealtimePostgreSQLRepository($this->connexion());
        $repository->enregistrer(TicketRealtime::emettre(ControlledSecretGenerator::secret(1), JoueurId::depuis(ControlledUuidGenerator::identifiant(1)), new \DateTimeImmutable('2026-12-20T11:59:00+00:00')));
        $repository->enregistrer(TicketRealtime::emettre(ControlledSecretGenerator::secret(2), JoueurId::depuis(ControlledUuidGenerator::identifiant(1)), new \DateTimeImmutable(self::MIDI)));

        // When on purge a midi pile
        $purgeur = new TicketsRealtimeExpiresPurgeur($this->connexion());
        $supprimes = $purgeur->purger(new \DateTimeImmutable(self::MIDI));

        // Then le premier est parti, le second reste
        self::assertSame('tickets realtime', $purgeur->nom());
        self::assertSame(1, $supprimes);
        self::assertSame(1, $this->compter('ticket_realtime'));
    }

    private function unJoueur(int $numero): void
    {
        (new JoueurPostgreSQLRepository($this->connexion()))->enregistrer(JoueurBuilder::unJoueur()->avecId(ControlledUuidGenerator::identifiant($numero))->build());
    }
}
