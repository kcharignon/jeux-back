<?php

declare(strict_types=1);

namespace App\Tests\Identite\Domain\Model;

use App\Identite\Domain\Model\JoueurId;
use App\Identite\Domain\Model\TicketRealtime;
use App\Tests\Helper\Secret\ControlledSecretGenerator;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TicketRealtimeTest extends TestCase
{
    public function testUnTicketNeGardeQueLEmpreinteDuSecretEtExpireAuBoutDe30Secondes(): void
    {
        // When un ticket est emis a midi
        $secret = ControlledSecretGenerator::secret(1);
        $ticket = TicketRealtime::emettre($secret, JoueurId::depuis(ControlledUuidGenerator::identifiant(1)), new \DateTimeImmutable('2026-12-20T12:00:00+00:00'));

        // Then il porte l'empreinte SHA-256 du secret (64 hexadecimaux), jamais le secret, et expire a midi et 30 s
        self::assertSame(hash('sha256', $secret), $ticket->empreinte());
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $ticket->empreinte());
        self::assertNotSame($secret, $ticket->empreinte());
        self::assertSame('2026-12-20T12:00:30+00:00', $ticket->expireLe()->format(\DATE_ATOM));
        self::assertSame(ControlledUuidGenerator::identifiant(1), $ticket->joueurId()->valeur());
    }

    #[DataProvider('secretsMalFormes')]
    public function testUnSecretMalFormeNAPasLaForme(string $secret): void
    {
        self::assertFalse(TicketRealtime::aLaForme($secret));
    }

    public function testUnSecretDe43CaracteresBase64urlALaForme(): void
    {
        self::assertTrue(TicketRealtime::aLaForme(ControlledSecretGenerator::secret(1)));
        self::assertTrue(TicketRealtime::aLaForme(str_repeat('A-_9', 10).'abc'));
    }

    /** @return iterable<string, array{string}> */
    public static function secretsMalFormes(): iterable
    {
        yield 'vide' => [''];
        yield 'trop court' => [str_repeat('a', 42)];
        yield 'trop long' => [str_repeat('a', 44)];
        yield 'caractere interdit' => [str_repeat('a', 42).'+'];
        yield 'espace' => [str_repeat('a', 42).' '];
        yield 'fin de ligne' => [str_repeat('a', 43)."\n"];
    }
}
