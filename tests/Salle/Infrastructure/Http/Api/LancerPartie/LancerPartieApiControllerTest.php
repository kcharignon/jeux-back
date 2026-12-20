<?php

declare(strict_types=1);

namespace App\Tests\Salle\Infrastructure\Http\Api\LancerPartie;

use App\Salle\Application\Command\LancerPartie\LancerPartieCommand;
use App\Salle\Application\Query\LireSalle\JoueurDansSalleDTO;
use App\Salle\Application\Query\LireSalle\LireSalleQuery;
use App\Salle\Application\Query\LireSalle\PartieEnCoursDTO;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Salle\Domain\Exception\SalleException;
use App\Salle\Infrastructure\Http\Api\LancerPartie\LancerPartieApiController;
use App\Salle\Infrastructure\Http\Api\LancerPartie\LancerPartieCorps;
use App\Shared\Infrastructure\Http\JoueurAuthentifie;
use App\Tests\Helper\Bus\SpyCommandBus;
use App\Tests\Helper\Bus\StubQueryBus;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class LancerPartieApiControllerTest extends TestCase
{
    public function testLancerRendLaSalleAvecSaPartieEn201EtLocation(): void
    {
        // Given une salle qui, une fois la partie lancee, la porte
        $id = ControlledUuidGenerator::identifiant(1);
        $commandes = new SpyCommandBus();
        $requetes = new StubQueryBus();
        $requetes->repondre(LireSalleQuery::class, new SalleDTO('K7M2QX', 8, '2026-12-20T20:00:00+00:00', 5, [new JoueurDansSalleDTO('MEMBREAB', 'Léa', true, true)], new PartieEnCoursDTO('dessine-des-mots', ControlledUuidGenerator::identifiant(9))));

        // When l'hote lance « dessine-des-mots » (code tape en minuscules)
        $reponse = (new LancerPartieApiController($commandes, $requetes))('k7m2qx', new JoueurAuthentifie($id, 'Léa'), new LancerPartieCorps('dessine-des-mots'));

        // Then la commande porte le joueur du jeton, 201 + Location, et la salle porte `partie`
        self::assertEquals([new LancerPartieCommand('k7m2qx', $id, 'dessine-des-mots')], $commandes->commandes());
        self::assertEquals([new LireSalleQuery('k7m2qx', $id)], $requetes->requetes());
        self::assertSame(201, $reponse->getStatusCode());
        self::assertSame('/api/v1/salles/K7M2QX', $reponse->headers->get('Location'));
        $corps = json_decode((string) $reponse->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($corps);
        self::assertSame(['jeu' => 'dessine-des-mots', 'id' => ControlledUuidGenerator::identifiant(9)], $corps['partie']);
        self::assertStringNotContainsString($id, (string) $reponse->getContent());
    }

    public function testLesRefusDuDomaineRemontentSansLecture(): void
    {
        $commandes = new SpyCommandBus();
        $commandes->echouer(SalleException::pasHote());
        $requetes = new StubQueryBus();

        try {
            (new LancerPartieApiController($commandes, $requetes))('K7M2QX', new JoueurAuthentifie(ControlledUuidGenerator::identifiant(2), 'Bruno'), new LancerPartieCorps('dessine-des-mots'));
            self::fail('PAS_HOTE attendu.');
        } catch (SalleException $refus) {
            self::assertSame('PAS_HOTE', $refus->codeErreur());
        }
        self::assertSame([], $requetes->requetes());
    }

    public function testUneSalleIntrouvableApresLeLancementEstUneErreurInterne(): void
    {
        $requetes = new StubQueryBus();
        $requetes->repondre(LireSalleQuery::class, null);

        $this->expectException(\LogicException::class);
        (new LancerPartieApiController(new SpyCommandBus(), $requetes))('K7M2QX', new JoueurAuthentifie(ControlledUuidGenerator::identifiant(1), 'Léa'), new LancerPartieCorps('dessine-des-mots'));
    }
}
