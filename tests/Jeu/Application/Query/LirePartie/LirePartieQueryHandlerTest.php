<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Application\Query\LirePartie;

use App\Jeu\Application\Query\LirePartie\EvenementPartieDTO;
use App\Jeu\Application\Query\LirePartie\LirePartieQuery;
use App\Jeu\Application\Query\LirePartie\LirePartieQueryHandler;
use App\Jeu\Application\Query\LirePartie\PartieBruteDTO;
use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Domain\Jeux\DessineDesMots\DessineDesMotsRegles;
use App\Jeu\Domain\Service\AleaDeGraine;
use App\Tests\Helper\InMemoryLoader\PartieInMemoryLoader;
use App\Tests\Helper\Jeu\CatalogueDesJeuxFixe;
use App\Tests\Helper\Jeu\DictionnaireEnMemoire;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class LirePartieQueryHandlerTest extends TestCase
{
    private DessineDesMotsRegles $regles;
    private PartieBruteDTO $partie;
    private string $id;

    protected function setUp(): void
    {
        $this->id = ControlledUuidGenerator::identifiant(9);
        $this->regles = new DessineDesMotsRegles(new DictionnaireEnMemoire(['abricot' => 1, 'bouteille' => 1, 'cerisier' => 1]));
        $etat = $this->regles->etatInitial(['MEMBREAB', 'MEMBREAC'], new AleaDeGraine(3, 0), new \DateTimeImmutable('2026-12-20T12:00:00+00:00'))->etat;
        $this->partie = new PartieBruteDTO($this->id, 'dessine-des-mots', 4, false, $etat);
    }

    public function testLaVueEstCelleDuMembreQuiLitEtLesEvenementsSArretentAuNumeroLu(): void
    {
        // Given une partie au numero 4, avec un evenement visible
        $evenements = [new EvenementPartieDTO(3, 'joueur.a_trouve', ['joueur' => 'MEMBREAC'])];
        $loader = new PartieInMemoryLoader($this->partie, $evenements);
        $handler = new LirePartieQueryHandler($loader, new CatalogueDesJeuxFixe($this->regles));

        // When le devineur la lit depuis le numero 2
        $dto = $handler(new LirePartieQuery($this->id, 'MEMBREAC', 2));

        // Then c'est sa vue (il ne voit pas les mots proposes), au numero 4, avec ce qu'il peut voir, demande de 2 a 4 pour LUI
        self::assertSame([$this->id, 'dessine-des-mots', 4, false], [$dto->id, $dto->jeu, $dto->seq, $dto->terminee]);
        self::assertNotNull($dto->vue);
        self::assertSame(['devineur', null], [$dto->vue['role'], $dto->vue['propositions']]);
        self::assertSame($evenements, $dto->evenements);
        self::assertSame([[$this->id, 'MEMBREAC', 2, 4]], $loader->appelsEvenements());
    }

    public function testLeDessinateurVoitSesPropositionsEtOnPeutNePasDemanderLaVueNiLesEvenements(): void
    {
        $loader = new PartieInMemoryLoader($this->partie);
        $handler = new LirePartieQueryHandler($loader, new CatalogueDesJeuxFixe($this->regles));

        $avecVue = $handler(new LirePartieQuery($this->id, 'MEMBREAB'));
        $sansVue = $handler(new LirePartieQuery($this->id, 'MEMBREAB', null, false));

        self::assertNotNull($avecVue->vue);
        self::assertSame('dessinateur', $avecVue->vue['role']);
        self::assertCount(3, (array) $avecVue->vue['propositions']);
        self::assertNull($sansVue->vue);
        self::assertSame([], $avecVue->evenements);
        self::assertSame([], $loader->appelsEvenements(), 'sans `depuisSeq`, aucun evenement n\'est lu');
    }

    public function testUnePartieInconnueEstIntrouvable(): void
    {
        $handler = new LirePartieQueryHandler(new PartieInMemoryLoader($this->partie), new CatalogueDesJeuxFixe($this->regles));

        $this->expectExceptionObject(PartieException::introuvable());
        $handler(new LirePartieQuery(ControlledUuidGenerator::identifiant(404), 'MEMBREAB'));
    }
}
