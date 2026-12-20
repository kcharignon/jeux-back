<?php

declare(strict_types=1);

namespace App\Tests\Salle\Application\Command\TerminerPartie;

use App\Salle\Application\Command\TerminerPartie\TerminerPartieCommand;
use App\Salle\Application\Command\TerminerPartie\TerminerPartieHandler;
use App\Tests\Helper\Builder\SalleBuilder;
use App\Tests\Helper\InMemoryRepository\SalleInMemoryRepository;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class TerminerPartieHandlerTest extends TestCase
{
    private SalleInMemoryRepository $salles;
    private TerminerPartieHandler $handler;

    protected function setUp(): void
    {
        $this->salles = new SalleInMemoryRepository();
        $this->handler = new TerminerPartieHandler($this->salles);
    }

    public function testLaSalleQuiJouaitLaPartieEstLibreEtLeJournalLeDit(): void
    {
        // Given une salle qui joue la partie 9
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->avecPartie('dessine-des-mots', 9)->build());

        // When le jeu dit qu'elle est finie
        ($this->handler)(new TerminerPartieCommand(ControlledUuidGenerator::identifiant(9)));

        // Then la salle n'a plus de partie, et le journal annonce la fin (sans rien de secret)
        self::assertNull($this->salles->lire('K7M2QX')?->partie());
        $evenements = $this->salles->evenements('K7M2QX');
        self::assertSame(['partie.terminee'], array_map(static fn ($e): string => $e->type(), $evenements));
        self::assertSame(['partieId' => ControlledUuidGenerator::identifiant(9)], $evenements[0]->donnees());
    }

    public function testUneAutrePartieUneSalleDisparueOuDejaLibreNeChangentRien(): void
    {
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecPartie('dessine-des-mots', 9)->build());
        $avant = $this->salles->nombreDEnregistrements();

        // Une autre partie, une partie inconnue : sans reproche
        ($this->handler)(new TerminerPartieCommand(ControlledUuidGenerator::identifiant(10)));
        ($this->handler)(new TerminerPartieCommand(ControlledUuidGenerator::identifiant(404)));
        self::assertSame($avant, $this->salles->nombreDEnregistrements());
        self::assertSame(ControlledUuidGenerator::identifiant(9), $this->salles->lire('K7M2QX')?->partie()?->id);

        // Et une fin dite deux fois ne journalise qu'une fois
        ($this->handler)(new TerminerPartieCommand(ControlledUuidGenerator::identifiant(9)));
        ($this->handler)(new TerminerPartieCommand(ControlledUuidGenerator::identifiant(9)));
        self::assertCount(1, $this->salles->evenements('K7M2QX'));
    }
}
