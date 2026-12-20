<?php

declare(strict_types=1);

namespace App\Tests\Identite\Infrastructure\Acl;

use App\Identite\Application\Query\LireMoi\JoueurDansSalleDTO;
use App\Identite\Application\Query\LireMoi\SalleCouranteDTO;
use App\Identite\Infrastructure\Acl\SalleCouranteAcl;
use App\Salle\Application\Query\LireSalle\JoueurDansSalleDTO as JoueurDeSalleDTO;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Salle\Application\Query\LireSalleCourante\LireSalleCouranteQuery;
use App\Tests\Helper\Bus\StubQueryBus;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class SalleCouranteAclTest extends TestCase
{
    public function testTraduitLaSalleDeSalleDansLesDtoDIdentite(): void
    {
        // Given une salle rendue par le contexte Salle
        $id = ControlledUuidGenerator::identifiant(1);
        $requetes = new StubQueryBus();
        $requetes->repondre(LireSalleCouranteQuery::class, new SalleDTO('K7M2QX', 8, '2026-12-20T20:00:00+00:00', 3, [new JoueurDeSalleDTO('MEMBREAB', 'Léa', true, true), new JoueurDeSalleDTO('MEMBREAC', 'Bruno', false, false)]));

        // When Identite la lit pour le joueur
        $salle = (new SalleCouranteAcl($requetes))->lire($id);

        // Then elle est traduite champ pour champ dans ses propres DTO, apres la requete publiee par Salle
        self::assertEquals([new LireSalleCouranteQuery($id)], $requetes->requetes());
        self::assertEquals(
            new SalleCouranteDTO('K7M2QX', 8, '2026-12-20T20:00:00+00:00', 3, [new JoueurDansSalleDTO('MEMBREAB', 'Léa', true, true), new JoueurDansSalleDTO('MEMBREAC', 'Bruno', false, false)]),
            $salle,
        );
    }

    public function testLaPartieEnCoursEstTraduiteAussi(): void
    {
        // Given une salle qui joue
        $id = ControlledUuidGenerator::identifiant(1);
        $requetes = new StubQueryBus();
        $requetes->repondre(LireSalleCouranteQuery::class, new SalleDTO('K7M2QX', 8, '2026-12-20T20:00:00+00:00', 5, [new JoueurDeSalleDTO('MEMBREAB', 'Léa', true, true)], new \App\Salle\Application\Query\LireSalle\PartieEnCoursDTO('dessine-des-mots', ControlledUuidGenerator::identifiant(9))));

        // When Identite la lit
        $salle = (new SalleCouranteAcl($requetes))->lire($id);

        // Then la partie est dans le DTO d'Identite
        self::assertEquals(new \App\Identite\Application\Query\LireMoi\PartieEnCoursDTO('dessine-des-mots', ControlledUuidGenerator::identifiant(9)), $salle?->partie);
    }

    public function testSansSalleRendNull(): void
    {
        $requetes = new StubQueryBus();
        $requetes->repondre(LireSalleCouranteQuery::class, null);

        self::assertNull((new SalleCouranteAcl($requetes))->lire(ControlledUuidGenerator::identifiant(1)));
    }
}
