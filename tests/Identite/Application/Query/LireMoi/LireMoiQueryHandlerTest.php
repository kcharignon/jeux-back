<?php

declare(strict_types=1);

namespace App\Tests\Identite\Application\Query\LireMoi;

use App\Identite\Application\Loader\JoueurActifDTO;
use App\Identite\Application\Query\LireMoi\JoueurDansSalleDTO;
use App\Identite\Application\Query\LireMoi\LireMoiQuery;
use App\Identite\Application\Query\LireMoi\LireMoiQueryHandler;
use App\Identite\Application\Query\LireMoi\SalleCouranteDTO;
use App\Identite\Domain\Exception\JoueurException;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryLoader\JoueurInMemoryLoader;
use App\Tests\Helper\InMemoryLoader\SalleCouranteInMemoryLoader;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class LireMoiQueryHandlerTest extends TestCase
{
    public function testRendLePseudoEtLaSalleCourante(): void
    {
        // Given un joueur connu qui se trouve dans une salle
        $id = ControlledUuidGenerator::identifiant(1);
        $joueurs = new JoueurInMemoryLoader();
        $joueurs->programmer(new JoueurActifDTO($id, 'Léa', new \DateTimeImmutable('2026-12-20T20:00:00+00:00')));
        $salle = new SalleCouranteDTO('K7M2QX', 8, '2026-12-20T20:00:00+00:00', 3, [new JoueurDansSalleDTO('MEMBREAB', 'Léa', true, true)]);
        $salles = new SalleCouranteInMemoryLoader();
        $salles->programmer($salle);

        // When on lit « moi »
        $dto = (new LireMoiQueryHandler($joueurs, $salles, new FrozenClock()))(new LireMoiQuery($id));

        // Then le pseudo et la salle sont rendus tels quels, la salle demandee pour ce joueur
        self::assertSame('Léa', $dto->pseudo);
        self::assertSame($salle, $dto->salleCourante);
        self::assertSame([$id], $salles->appels());
    }

    public function testSansSalleLaSalleCouranteEstNull(): void
    {
        // Given un joueur connu qui n'est dans aucune salle
        $id = ControlledUuidGenerator::identifiant(1);
        $joueurs = new JoueurInMemoryLoader();
        $joueurs->programmer(new JoueurActifDTO($id, 'Léa', new \DateTimeImmutable('2026-12-20T20:00:00+00:00')));

        // When on lit « moi »
        $dto = (new LireMoiQueryHandler($joueurs, new SalleCouranteInMemoryLoader(), new FrozenClock()))(new LireMoiQuery($id));

        // Then salleCourante est null
        self::assertNull($dto->salleCourante);
    }

    public function testUnJoueurInconnuEstNonAuthentifieEtLaSalleNEstPasCherchee(): void
    {
        // Given un joueur inconnu
        $salles = new SalleCouranteInMemoryLoader();
        $handler = new LireMoiQueryHandler(new JoueurInMemoryLoader(), $salles, new FrozenClock());

        // Then NON_AUTHENTIFIE, sans interroger les salles
        try {
            $handler(new LireMoiQuery(ControlledUuidGenerator::identifiant(1)));
            self::fail('NON_AUTHENTIFIE attendu.');
        } catch (JoueurException $exception) {
            self::assertSame('NON_AUTHENTIFIE', $exception->codeErreur());
        }
        self::assertSame([], $salles->appels());
    }
}
