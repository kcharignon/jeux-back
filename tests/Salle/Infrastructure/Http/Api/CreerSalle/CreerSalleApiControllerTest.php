<?php

declare(strict_types=1);

namespace App\Tests\Salle\Infrastructure\Http\Api\CreerSalle;

use App\Shared\Infrastructure\Http\JoueurAuthentifie;
use App\Salle\Application\Command\CreerSalle\CreerSalleCommand;
use App\Salle\Application\Query\LireSalle\JoueurDansSalleDTO;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Salle\Application\Query\LireSalleCourante\LireSalleCouranteQuery;
use App\Salle\Domain\Exception\SalleException;
use App\Salle\Infrastructure\Http\Api\CreerSalle\CreerSalleApiController;
use App\Salle\Infrastructure\Http\Api\PseudoFacultatifCorps;
use App\Tests\Helper\Bus\SpyCommandBus;
use App\Tests\Helper\Bus\StubQueryBus;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class CreerSalleApiControllerTest extends TestCase
{
    public function testSansCorpsLeSalleEstCreeeAvecLePseudoDuJoueur(): void
    {
        // Given un joueur courant « Léa » et une lecture programmee
        $id = ControlledUuidGenerator::identifiant(1);
        $commandes = new SpyCommandBus();
        $requetes = new StubQueryBus();
        $requetes->repondre(LireSalleCouranteQuery::class, $this->salle());

        // When il cree une salle sans corps
        $reponse = (new CreerSalleApiController($commandes, $requetes))(new JoueurAuthentifie($id, 'Léa'));

        // Then la commande porte le joueur du jeton et son pseudo ; 201 + Location sur le code ; les 4 cles du contrat
        self::assertEquals([new CreerSalleCommand($id, 'Léa')], $commandes->commandes());
        self::assertEquals([new LireSalleCouranteQuery($id)], $requetes->requetes());
        self::assertSame(201, $reponse->getStatusCode());
        self::assertSame('/api/v1/salles/K7M2QX', $reponse->headers->get('Location'));
        self::assertSame(['code', 'capacite', 'expireLe', 'seq', 'joueurs', 'partie'], array_keys($this->corps($reponse->getContent())));
    }

    public function testLePseudoDuCorpsRemplaceCeluiDuJoueur(): void
    {
        $commandes = new SpyCommandBus();
        $requetes = new StubQueryBus();
        $requetes->repondre(LireSalleCouranteQuery::class, $this->salle());
        $id = ControlledUuidGenerator::identifiant(1);

        (new CreerSalleApiController($commandes, $requetes))(new JoueurAuthentifie($id, 'Léa'), new PseudoFacultatifCorps('Léa à la table'));
        (new CreerSalleApiController($commandes, $requetes))(new JoueurAuthentifie($id, 'Léa'), new PseudoFacultatifCorps(null));

        self::assertEquals([new CreerSalleCommand($id, 'Léa à la table'), new CreerSalleCommand($id, 'Léa')], $commandes->commandes());
    }

    public function testUnPseudoRefuseParLeDomaineRemonteSansLecture(): void
    {
        $commandes = new SpyCommandBus();
        $commandes->echouer(SalleException::pseudoInvalide());
        $requetes = new StubQueryBus();

        try {
            (new CreerSalleApiController($commandes, $requetes))(new JoueurAuthentifie(ControlledUuidGenerator::identifiant(1), 'Léa'), new PseudoFacultatifCorps('a'));
            self::fail('PSEUDO_INVALIDE attendu.');
        } catch (SalleException $exception) {
            self::assertSame('PSEUDO_INVALIDE', $exception->codeErreur());
        }
        self::assertSame([], $requetes->requetes());
    }

    public function testUneSalleIntrouvableApresCreationEstUneErreurDeLogique(): void
    {
        $requetes = new StubQueryBus();
        $requetes->repondre(LireSalleCouranteQuery::class, null);

        $this->expectException(\LogicException::class);
        (new CreerSalleApiController(new SpyCommandBus(), $requetes))(new JoueurAuthentifie(ControlledUuidGenerator::identifiant(1), 'Léa'));
    }

    private function salle(): SalleDTO
    {
        return new SalleDTO('K7M2QX', 8, '2026-12-20T20:00:00+00:00', 3, [new JoueurDansSalleDTO('MEMBREAB', 'Léa', true, true)]);
    }

    /** @return array<string, mixed> */
    private function corps(string|false $contenu): array
    {
        $decode = json_decode((string) $contenu, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($decode);

        /** @var array<string, mixed> $decode */
        return $decode;
    }
}
