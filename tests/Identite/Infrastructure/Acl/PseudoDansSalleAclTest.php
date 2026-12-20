<?php

declare(strict_types=1);

namespace App\Tests\Identite\Infrastructure\Acl;

use App\Identite\Infrastructure\Acl\PseudoDansSalleAcl;
use App\Salle\Application\Command\ChangerPseudoMembre\ChangerPseudoMembreCommand;
use App\Tests\Helper\Bus\SpyCommandBus;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class PseudoDansSalleAclTest extends TestCase
{
    public function testTraduitLePortEnCommandePublieeParSalle(): void
    {
        $commandes = new SpyCommandBus();

        (new PseudoDansSalleAcl($commandes))->renommerMembre(ControlledUuidGenerator::identifiant(1), 'Lea la boss');

        self::assertEquals([new ChangerPseudoMembreCommand(ControlledUuidGenerator::identifiant(1), 'Lea la boss')], $commandes->commandes());
    }
}
