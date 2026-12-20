<?php

declare(strict_types=1);

namespace App\Tests\Salle\Infrastructure\Http\Api\QuitterSalle;

use App\Shared\Infrastructure\Http\JoueurAuthentifie;
use App\Salle\Application\Command\QuitterSalle\QuitterSalleCommand;
use App\Salle\Infrastructure\Http\Api\QuitterSalle\QuitterSalleApiController;
use App\Tests\Helper\Bus\SpyCommandBus;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class QuitterSalleApiControllerTest extends TestCase
{
    public function testEnvoieLaCommandeEtRepond204SansCorps(): void
    {
        $id = ControlledUuidGenerator::identifiant(1);
        $commandes = new SpyCommandBus();

        $reponse = (new QuitterSalleApiController($commandes))('K7M2QX', new JoueurAuthentifie($id, 'Léa'));

        self::assertEquals([new QuitterSalleCommand('K7M2QX', $id)], $commandes->commandes());
        self::assertSame(204, $reponse->getStatusCode());
        self::assertSame('', $reponse->getContent());
    }
}
