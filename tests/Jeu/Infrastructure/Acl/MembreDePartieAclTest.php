<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Infrastructure\Acl;

use App\Jeu\Infrastructure\Acl\MembreDePartieAcl;
use App\Salle\Application\Query\LireSalle\JoueurDansSalleDTO;
use App\Salle\Application\Query\LireSalle\PartieEnCoursDTO;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Salle\Application\Query\LireSalleCourante\LireSalleCouranteQuery;
use App\Tests\Helper\Bus\StubQueryBus;
use PHPUnit\Framework\TestCase;

final class MembreDePartieAclTest extends TestCase
{
    private function salle(?PartieEnCoursDTO $partie): SalleDTO
    {
        return new SalleDTO('K7M2QX', 8, '2026-12-20T20:00:00+00:00', 4, [
            new JoueurDansSalleDTO('LEAAAAAA', 'Léa', true, false),
            new JoueurDansSalleDTO('BRUNOAAA', 'Bruno', false, true),
        ], $partie);
    }

    public function testLeMembreEstCeluiQuiEstMoiDansLaSalleQuiJoueLaPartie(): void
    {
        $requetes = new StubQueryBus();
        $requetes->repondre(LireSalleCouranteQuery::class, $this->salle(new PartieEnCoursDTO('dessine-des-mots', 'partie-9')));

        self::assertSame('BRUNOAAA', (new MembreDePartieAcl($requetes))->lire('partie-9', 'uuid-bruno'));
        $requete = $requetes->requetes()[0];
        self::assertInstanceOf(LireSalleCouranteQuery::class, $requete);
        self::assertSame('uuid-bruno', $requete->joueurId);
    }

    public function testUneAutrePartieOuAucunePartieNeDonneRien(): void
    {
        $requetes = new StubQueryBus();
        $acl = new MembreDePartieAcl($requetes);

        $requetes->repondre(LireSalleCouranteQuery::class, $this->salle(new PartieEnCoursDTO('dessine-des-mots', 'partie-1')));
        self::assertNull($acl->lire('partie-9', 'uuid-bruno'));

        $requetes->repondre(LireSalleCouranteQuery::class, $this->salle(null));
        self::assertNull($acl->lire('partie-9', 'uuid-bruno'));
    }

    public function testUneSalleSansLeDemandeurNeDonneRien(): void
    {
        // Given une lecture de salle ou personne n'est « moi » (ne devrait pas arriver, mais le port ne doit rien inventer)
        $requetes = new StubQueryBus();
        $requetes->repondre(LireSalleCouranteQuery::class, new SalleDTO('K7M2QX', 8, '2026-12-20T20:00:00+00:00', 4, [new JoueurDansSalleDTO('LEAAAAAA', 'Léa', true, false)], new PartieEnCoursDTO('dessine-des-mots', 'partie-9')));

        self::assertNull((new MembreDePartieAcl($requetes))->lire('partie-9', 'uuid-bruno'));
    }

    public function testUnJoueurSansSalleNEstDansAucunePartie(): void
    {
        $requetes = new StubQueryBus();
        $requetes->repondre(LireSalleCouranteQuery::class, null);

        self::assertNull((new MembreDePartieAcl($requetes))->lire('partie-9', 'uuid-bruno'));
    }
}
