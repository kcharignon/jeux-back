<?php

declare(strict_types=1);

namespace App\Tests\Salle\Application\Query\LireSalle;

use App\Salle\Application\Query\LireSalle\JoueurDansSalleDTO;
use App\Salle\Application\Query\LireSalle\LireSalleQuery;
use App\Salle\Application\Query\LireSalle\LireSalleQueryHandler;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Salle\Domain\Exception\SalleException;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryLoader\SalleInMemoryLoader;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class LireSalleQueryHandlerTest extends TestCase
{
    public function testUnMembreLitLaSalleEtLeLoaderRecoitLeCodeTelQueSaisi(): void
    {
        // Given une salle dont le demandeur est membre
        $joueur = ControlledUuidGenerator::identifiant(1);
        $salle = new SalleDTO('K7M2QX', 8, '2026-12-20T20:00:00+00:00', 3, [new JoueurDansSalleDTO('MEMBREAB', 'Lea', true, true), new JoueurDansSalleDTO('MEMBREAC', 'Bruno', false, false)]);
        $loader = new SalleInMemoryLoader();
        $loader->programmerParCode($salle);
        $horloge = new FrozenClock();

        // When il la lit avec le code en minuscules (la normalisation est le travail du Loader)
        $dto = (new LireSalleQueryHandler($loader, $horloge))(new LireSalleQuery('k7m2qx', $joueur));

        // Then il recoit la salle, et le loader a ete interroge pour lui, a l'instant present
        self::assertSame($salle, $dto);
        self::assertEquals([['k7m2qx', $joueur, $horloge->maintenant()]], $loader->appelsParCode());
    }

    public function testUnNonMembreEstRefuse(): void
    {
        // Given une salle ou personne n'est « moi »
        $loader = new SalleInMemoryLoader();
        $loader->programmerParCode(new SalleDTO('K7M2QX', 8, '2026-12-20T20:00:00+00:00', 3, [new JoueurDansSalleDTO('MEMBREAB', 'Lea', true, false)]));

        $this->attendre('PAS_DANS_LA_SALLE', new LireSalleQueryHandler($loader, new FrozenClock()), 'K7M2QX');
    }

    public function testUneSalleQueLeLoaderNeConnaitPasEstIntrouvable(): void
    {
        // Given un loader qui ne connait aucune salle (code inconnu, mal forme ou expire : meme resultat)
        $handler = new LireSalleQueryHandler(new SalleInMemoryLoader(), new FrozenClock());

        $this->attendre('SALLE_INTROUVABLE', $handler, 'K7M2QX');
        $this->attendre('SALLE_INTROUVABLE', $handler, 'abc');
    }

    private function attendre(string $code, LireSalleQueryHandler $handler, string $codeSalle): void
    {
        try {
            $handler(new LireSalleQuery($codeSalle, ControlledUuidGenerator::identifiant(1)));
            self::fail($code.' attendu.');
        } catch (SalleException $exception) {
            self::assertSame($code, $exception->codeErreur());
        }
    }
}
