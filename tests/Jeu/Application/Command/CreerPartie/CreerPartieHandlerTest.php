<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Application\Command\CreerPartie;

use App\Jeu\Application\Command\CreerPartie\CreerPartieCommand;
use App\Jeu\Application\Command\CreerPartie\CreerPartieHandler;
use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Domain\Model\PartieId;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryRepository\PartieInMemoryRepository;
use App\Tests\Helper\Jeu\CatalogueDesJeuxFixe;
use App\Tests\Helper\Jeu\MiniJeuDeComptage;
use App\Tests\Helper\Random\SeededRandomSource;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class CreerPartieHandlerTest extends TestCase
{
    private PartieInMemoryRepository $parties;
    private CreerPartieHandler $handler;

    protected function setUp(): void
    {
        $this->parties = new PartieInMemoryRepository();
        $this->handler = new CreerPartieHandler(new CatalogueDesJeuxFixe(new MiniJeuDeComptage()), $this->parties, new SeededRandomSource(5), new FrozenClock('2026-12-20T12:00:00+00:00'));
    }

    public function testCreeLaPartieAvecUneGraineTireeEtLesEvenementsDuDebut(): void
    {
        // Given une demande de partie de comptage a deux
        $id = ControlledUuidGenerator::identifiant(9);

        // When elle est traitee
        ($this->handler)(new CreerPartieCommand($id, 'comptage', ['JOUEUR01', 'JOUEUR02']));

        // Then la partie existe, a ses joueurs dans l'ordre, une graine, et le debut est ecrit au journal (numero 0)
        $partie = $this->parties->trouver(PartieId::depuis($id));
        self::assertNotNull($partie);
        self::assertSame('comptage', $partie->jeu());
        self::assertSame(['JOUEUR01', 'JOUEUR02'], $partie->joueurs());
        self::assertGreaterThan(0, $partie->graine());
        self::assertSame([0, 0, 0], array_column($this->parties->evenementsEcrits(), 'seq'));
    }

    public function testUnJeuInconnuEstRefuse(): void
    {
        $this->expectExceptionObject(PartieException::jeuInconnu());
        ($this->handler)(new CreerPartieCommand(ControlledUuidGenerator::identifiant(9), 'poker', ['JOUEUR01', 'JOUEUR02']));
    }

    public function testUnNombreDeJoueursHorsBornesEstRefuseEtRienNEstEcrit(): void
    {
        try {
            ($this->handler)(new CreerPartieCommand(ControlledUuidGenerator::identifiant(9), 'comptage', ['JOUEUR01']));
            self::fail('Un seul joueur doit etre refuse.');
        } catch (PartieException $refus) {
            self::assertSame('NOMBRE_DE_JOUEURS_INVALIDE', $refus->codeErreur());
        }
        self::assertNull($this->parties->trouver(PartieId::depuis(ControlledUuidGenerator::identifiant(9))));
    }
}
