<?php

declare(strict_types=1);

namespace App\Tests\Salle\Infrastructure\Http\Api\LireSalle;

use App\Shared\Infrastructure\Http\JoueurAuthentifie;
use App\Salle\Application\Query\LireSalle\JoueurDansSalleDTO;
use App\Salle\Application\Query\LireSalle\LireSalleQuery;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Salle\Domain\Exception\SalleException;
use App\Salle\Infrastructure\Http\Api\LireSalle\LireSalleApiController;
use App\Tests\Helper\Bus\StubQueryBus;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class LireSalleApiControllerTest extends TestCase
{
    public function testPoseLaRequetePourLeJoueurDuJetonEtRendLaSalleSansSonIdentifiant(): void
    {
        // Given une salle lisible
        $id = ControlledUuidGenerator::identifiant(1);
        $requetes = new StubQueryBus();
        $requetes->repondre(LireSalleQuery::class, new SalleDTO('K7M2QX', 8, '2026-12-20T20:00:00+00:00', 3, [new JoueurDansSalleDTO('MEMBREAB', 'Léa', true, true)]));

        // When le joueur lit la salle par le code de l'adresse
        $reponse = (new LireSalleApiController($requetes))('k7m2qx', new JoueurAuthentifie($id, 'Léa'));

        // Then la requete porte le code tel quel (le domaine le normalise) et le joueur du jeton ; 200 sans uuid
        self::assertEquals([new LireSalleQuery('k7m2qx', $id)], $requetes->requetes());
        self::assertSame(200, $reponse->getStatusCode());
        $corps = json_decode((string) $reponse->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($corps);
        self::assertSame(['code', 'capacite', 'expireLe', 'seq', 'joueurs', 'partie'], array_keys($corps));
        self::assertIsArray($corps['joueurs']);
        self::assertIsArray($corps['joueurs'][0]);
        self::assertSame(['id', 'pseudo', 'estHote', 'estMoi'], array_keys($corps['joueurs'][0]));
        self::assertStringNotContainsString($id, (string) $reponse->getContent());
    }

    public function testLesRefusDuDomaineRemontent(): void
    {
        $requetes = new StubQueryBus();
        $requetes->echouer(LireSalleQuery::class, SalleException::pasDansLaSalle());

        $this->expectException(SalleException::class);
        (new LireSalleApiController($requetes))('K7M2QX', new JoueurAuthentifie(ControlledUuidGenerator::identifiant(1), 'Léa'));
    }
}
