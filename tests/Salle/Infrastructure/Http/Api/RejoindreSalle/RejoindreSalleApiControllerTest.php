<?php

declare(strict_types=1);

namespace App\Tests\Salle\Infrastructure\Http\Api\RejoindreSalle;

use App\Shared\Infrastructure\Http\JoueurAuthentifie;
use App\Salle\Application\Command\RejoindreSalle\RejoindreSalleCommand;
use App\Salle\Application\Query\LireSalle\JoueurDansSalleDTO;
use App\Salle\Application\Query\LireSalle\LireSalleQuery;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Salle\Domain\Exception\SalleException;
use App\Salle\Infrastructure\Http\Api\PseudoFacultatifCorps;
use App\Salle\Infrastructure\Http\Api\RejoindreSalle\RejoindreSalleApiController;
use App\Tests\Helper\Bus\SpyCommandBus;
use App\Tests\Helper\Bus\StubQueryBus;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class RejoindreSalleApiControllerTest extends TestCase
{
    private SpyCommandBus $commandes;
    private StubQueryBus $requetes;
    private JoueurAuthentifie $joueur;

    protected function setUp(): void
    {
        $this->commandes = new SpyCommandBus();
        $this->requetes = new StubQueryBus();
        $this->requetes->repondre(LireSalleQuery::class, new SalleDTO('K7M2QX', 8, '2026-12-20T20:00:00+00:00', 3, [new JoueurDansSalleDTO('MEMBREAB', 'Léa', true, true)]));
        $this->joueur = new JoueurAuthentifie(ControlledUuidGenerator::identifiant(2), 'Bruno');
    }

    public function testRejoindreSansCorpsUtiliseLePseudoDuJoueurEtRendLaSalle(): void
    {
        // When le joueur rejoint par le code de l'adresse
        $reponse = $this->controller(5)('k7m2qx', Request::create('/'), $this->joueur);

        // Then commande avec son pseudo, lecture pour lui, 200 et les cles du contrat
        self::assertEquals([new RejoindreSalleCommand('k7m2qx', ControlledUuidGenerator::identifiant(2), 'Bruno')], $this->commandes->commandes());
        self::assertEquals([new LireSalleQuery('k7m2qx', ControlledUuidGenerator::identifiant(2))], $this->requetes->requetes());
        self::assertSame(200, $reponse->getStatusCode());
        $corps = json_decode((string) $reponse->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($corps);
        self::assertSame(['code', 'capacite', 'expireLe', 'seq', 'joueurs', 'partie'], array_keys($corps));
    }

    public function testLePseudoDuCorpsRemplaceCeluiDuJoueur(): void
    {
        $this->controller(5)('K7M2QX', Request::create('/'), $this->joueur, new PseudoFacultatifCorps('Bruno2'));

        self::assertEquals([new RejoindreSalleCommand('K7M2QX', ControlledUuidGenerator::identifiant(2), 'Bruno2')], $this->commandes->commandes());
    }

    public function testSeuleUneSalleIntrouvableCompteDansLePlafondDesEssais(): void
    {
        // Given un plafond de 2 essais ratés
        $controller = $this->controller(2);
        $requete = Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.7']);

        // When trois essais reussissent ou echouent pour une autre raison (salle pleine, pseudo pris)
        $this->commandes->echouer(SalleException::pleine());
        for ($i = 0; $i < 3; ++$i) {
            $this->tenter($controller, $requete, 'SALLE_PLEINE');
        }

        // Then ils ne comptent pas : on peut encore faire 2 essais ratés
        $this->commandes->echouer(SalleException::introuvable());
        $this->tenter($controller, $requete, 'SALLE_INTROUVABLE');
        $this->tenter($controller, $requete, 'SALLE_INTROUVABLE');

        // Et le troisieme est refuse AVANT d'interroger les salles, avec un Retry-After
        $commandesAvant = count($this->commandes->commandes());
        try {
            $controller('ZZZZZZ', $requete, $this->joueur);
            self::fail('429 attendu.');
        } catch (TooManyRequestsHttpException $exception) {
            self::assertGreaterThanOrEqual(1, $exception->getHeaders()['Retry-After'] ?? 0);
        }
        self::assertCount($commandesAvant, $this->commandes->commandes());
    }

    public function testLePlafondEstParAdresse(): void
    {
        // Given un plafond de 1 essai rate, deja atteint par une adresse
        $controller = $this->controller(1);
        $this->commandes->echouer(SalleException::introuvable());
        $this->tenter($controller, Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.7']), 'SALLE_INTROUVABLE');

        // When une autre adresse essaie
        $this->tenter($controller, Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.8']), 'SALLE_INTROUVABLE');

        // Then elle n'est pas bloquee (elle atteint le domaine) ; la premiere, si
        $this->expectException(TooManyRequestsHttpException::class);
        $controller('ZZZZZZ', Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.7']), $this->joueur);
    }

    private function tenter(RejoindreSalleApiController $controller, Request $requete, string $codeAttendu): void
    {
        try {
            $controller('ZZZZZZ', $requete, $this->joueur);
            self::fail($codeAttendu.' attendu.');
        } catch (SalleException $exception) {
            self::assertSame($codeAttendu, $exception->codeErreur());
        }
    }

    private function controller(int $plafond): RejoindreSalleApiController
    {
        $limiteur = new RateLimiterFactory(['id' => 'code_inconnu', 'policy' => 'sliding_window', 'limit' => $plafond, 'interval' => '10 minutes'], new InMemoryStorage());

        return new RejoindreSalleApiController($this->commandes, $this->requetes, $limiteur, new FrozenClock());
    }
}
