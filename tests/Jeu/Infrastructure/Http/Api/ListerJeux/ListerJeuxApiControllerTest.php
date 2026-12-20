<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Infrastructure\Http\Api\ListerJeux;

use App\Jeu\Application\Query\ListerJeux\JeuDTO;
use App\Jeu\Application\Query\ListerJeux\JeuxDTO;
use App\Jeu\Application\Query\ListerJeux\ListerJeuxQuery;
use App\Jeu\Infrastructure\Http\Api\ListerJeux\ListerJeuxApiController;
use App\Tests\Helper\Bus\StubQueryBus;
use PHPUnit\Framework\TestCase;

final class ListerJeuxApiControllerTest extends TestCase
{
    public function testRendLaListeAuFormatDuContrat(): void
    {
        // Given un catalogue d'un jeu
        $requetes = new StubQueryBus();
        $requetes->repondre(ListerJeuxQuery::class, new JeuxDTO([new JeuDTO('dessine-des-mots', 'Dessine des mots', 2, 8)], 1));

        // When un joueur le demande
        $reponse = (new ListerJeuxApiController($requetes))();

        // Then 200 et `{member, totalItems}`
        self::assertEquals([new ListerJeuxQuery()], $requetes->requetes());
        self::assertSame(200, $reponse->getStatusCode());
        $corps = json_decode((string) $reponse->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($corps);
        self::assertSame(['member', 'totalItems'], array_keys($corps));
        self::assertSame(1, $corps['totalItems']);
        self::assertSame([['id' => 'dessine-des-mots', 'nom' => 'Dessine des mots', 'joueursMin' => 2, 'joueursMax' => 8]], $corps['member']);
    }
}
