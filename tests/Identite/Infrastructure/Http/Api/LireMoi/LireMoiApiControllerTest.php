<?php

declare(strict_types=1);

namespace App\Tests\Identite\Infrastructure\Http\Api\LireMoi;

use App\Identite\Application\Query\LireMoi\JoueurDansSalleDTO;
use App\Identite\Application\Query\LireMoi\LireMoiQuery;
use App\Identite\Application\Query\LireMoi\MoiDTO;
use App\Identite\Application\Query\LireMoi\SalleCouranteDTO;
use App\Identite\Infrastructure\Http\Api\LireMoi\LireMoiApiController;
use App\Shared\Infrastructure\Http\JoueurAuthentifie;
use App\Tests\Helper\Bus\StubQueryBus;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class LireMoiApiControllerTest extends TestCase
{
    public function testPoseLaRequetePourLeJoueurCourantEtRendSesCles(): void
    {
        // Given un joueur courant et une lecture programmee avec une salle
        $id = ControlledUuidGenerator::identifiant(1);
        $requetes = new StubQueryBus();
        $requetes->repondre(LireMoiQuery::class, new MoiDTO('Léa', new SalleCouranteDTO('K7M2QX', 8, '2026-12-20T20:00:00+00:00', 3, [new JoueurDansSalleDTO('MEMBREAB', 'Léa', true, true)])));

        // When le joueur lit « moi »
        $reponse = (new LireMoiApiController($requetes))(new JoueurAuthentifie($id, 'Léa'));

        // Then la requete porte son identifiant, la reponse est 200 et ne contient ni son uuid ni son expiration
        self::assertEquals([new LireMoiQuery($id)], $requetes->requetes());
        self::assertSame(200, $reponse->getStatusCode());
        $corps = json_decode((string) $reponse->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($corps);
        self::assertSame(['pseudo', 'salleCourante'], array_keys($corps));
        self::assertStringNotContainsString($id, (string) $reponse->getContent());
    }
}
