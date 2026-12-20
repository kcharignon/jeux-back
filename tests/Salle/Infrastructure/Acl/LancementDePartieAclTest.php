<?php

declare(strict_types=1);

namespace App\Tests\Salle\Infrastructure\Acl;

use App\Jeu\Application\Command\CreerPartie\CreerPartieCommand;
use App\Salle\Infrastructure\Acl\LancementDePartieAcl;
use App\Tests\Helper\Bus\SpyCommandBus;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class LancementDePartieAclTest extends TestCase
{
    public function testTraduitLePortEnCommandePubliee(): void
    {
        $commandes = new SpyCommandBus();

        (new LancementDePartieAcl($commandes))->lancer(ControlledUuidGenerator::identifiant(9), 'dessine-des-mots', ['MEMBREAB', 'MEMBREAC']);

        self::assertEquals([new CreerPartieCommand(ControlledUuidGenerator::identifiant(9), 'dessine-des-mots', ['MEMBREAB', 'MEMBREAC'])], $commandes->commandes());
    }
}
