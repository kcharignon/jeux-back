<?php

declare(strict_types=1);

namespace App\Tests\Salle\Infrastructure\Acl;

use App\Identite\Application\Command\ProlongerJoueurJusqua\ProlongerJoueurJusquaCommand;
use App\Salle\Infrastructure\Acl\ProlongationJoueurAcl;
use App\Tests\Helper\Bus\SpyCommandBus;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class ProlongationJoueurAclTest extends TestCase
{
    public function testTraduitLePortEnCommandePubliee(): void
    {
        $commandes = new SpyCommandBus();
        $instant = new \DateTimeImmutable('2026-12-20T20:00:00+00:00');

        (new ProlongationJoueurAcl($commandes))->prolongerJusqua(ControlledUuidGenerator::identifiant(1), $instant);

        self::assertEquals([new ProlongerJoueurJusquaCommand(ControlledUuidGenerator::identifiant(1), $instant)], $commandes->commandes());
    }
}
