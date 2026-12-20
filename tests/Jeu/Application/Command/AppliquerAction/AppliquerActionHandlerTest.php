<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Application\Command\AppliquerAction;

use App\Jeu\Application\Command\AppliquerAction\AppliquerActionCommand;
use App\Jeu\Application\Command\AppliquerAction\AppliquerActionHandler;
use App\Jeu\Application\Service\ApplicateurDAction;
use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Domain\Model\Partie;
use App\Jeu\Domain\Model\PartieId;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryRepository\PartieInMemoryRepository;
use App\Tests\Helper\Jeu\EcouteurDEvenementsEspion;
use App\Tests\Helper\Jeu\FinDePartieEspion;
use App\Tests\Helper\Jeu\CatalogueDesJeuxFixe;
use App\Tests\Helper\Jeu\MiniJeuDeComptage;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class AppliquerActionHandlerTest extends TestCase
{
    private PartieInMemoryRepository $parties;
    private FrozenClock $horloge;
    private AppliquerActionHandler $handler;
    private FinDePartieEspion $fin;
    private EcouteurDEvenementsEspion $ecouteur;
    private string $id;

    protected function setUp(): void
    {
        $this->id = ControlledUuidGenerator::identifiant(9);
        $this->horloge = new FrozenClock('2026-12-20T12:00:00+00:00');
        $regles = new MiniJeuDeComptage();
        $this->parties = new PartieInMemoryRepository();
        $this->parties->enregistrer(Partie::creer(PartieId::depuis($this->id), $regles, ['JOUEUR01', 'JOUEUR02'], 3, $this->horloge->maintenant()));
        $this->fin = new FinDePartieEspion();
        $this->ecouteur = new EcouteurDEvenementsEspion();
        $this->handler = new AppliquerActionHandler(new ApplicateurDAction(new CatalogueDesJeuxFixe($regles), $this->parties, $this->horloge, $this->fin, $this->ecouteur));
    }

    public function testAppliqueLActionEtEcritLeJournalEtLEtat(): void
    {
        // When le premier joueur ajoute 2
        ($this->handler)(new AppliquerActionCommand($this->id, 'a1', 'ajouter', 'JOUEUR01', ['valeur' => 2]));

        // Then la partie est a 2, au numero 1, et l'action est au journal
        $partie = $this->parties->trouver(PartieId::depuis($this->id));
        self::assertNotNull($partie);
        self::assertSame(1, $partie->seq());
        self::assertSame(2, $partie->etat()['total']);
        self::assertSame([1], array_column($this->parties->actionsEcrites(), 'seq'));
    }

    public function testLeServeurPasseLeTourQuandLeTempsEstEcoule(): void
    {
        // Given 31 secondes sans coup
        $this->horloge->avancerDe('31 seconds');

        // When le serveur emet `temps_ecoule` (action systeme : pas de joueur)
        ($this->handler)(new AppliquerActionCommand($this->id, 'temps-1', 'temps_ecoule', null));

        // Then le tour est passe au deuxieme joueur
        $partie = $this->parties->trouver(PartieId::depuis($this->id));
        self::assertNotNull($partie);
        self::assertSame('JOUEUR02', $partie->vuePour(new MiniJeuDeComptage(), 'JOUEUR02')['auTourDe']);
    }

    public function testUneActionRefuseeNEcritRien(): void
    {
        try {
            ($this->handler)(new AppliquerActionCommand($this->id, 'a1', 'ajouter', 'JOUEUR02', ['valeur' => 1]));
            self::fail('Ce n\'est pas son tour.');
        } catch (PartieException $refus) {
            self::assertSame('ACTION_ILLEGALE', $refus->codeErreur());
        }
        self::assertSame([], $this->parties->actionsEcrites());
    }

    public function testLesEcouteursRecoiventChaqueEvenementNouveauUneSeuleFois(): void
    {
        // When la meme action arrive deux fois (rejouee)
        ($this->handler)(new AppliquerActionCommand($this->id, 'a1', 'ajouter', 'JOUEUR01', ['valeur' => 2]));
        ($this->handler)(new AppliquerActionCommand($this->id, 'a1', 'ajouter', 'JOUEUR01', ['valeur' => 2]));

        // Then l'evenement n'a ete annonce qu'une fois, pour le bon jeu
        self::assertSame([['jeu' => 'comptage', 'type' => 'compte.ajoute']], $this->ecouteur->recus());
    }

    public function testLaSalleEstPreveneQuandLaPartieSeTermineEtUneSeuleFois(): void
    {
        // Given un total proche de la cible
        ($this->handler)(new AppliquerActionCommand($this->id, 'a1', 'ajouter', 'JOUEUR01', ['valeur' => 3]));
        ($this->handler)(new AppliquerActionCommand($this->id, 'a2', 'ajouter', 'JOUEUR02', ['valeur' => 3]));
        self::assertSame([], $this->fin->terminees());

        // When un joueur atteint la cible (10), puis que son action est rejouee
        ($this->handler)(new AppliquerActionCommand($this->id, 'a3', 'ajouter', 'JOUEUR01', ['valeur' => 3]));
        ($this->handler)(new AppliquerActionCommand($this->id, 'a4', 'ajouter', 'JOUEUR02', ['valeur' => 3]));
        ($this->handler)(new AppliquerActionCommand($this->id, 'a4', 'ajouter', 'JOUEUR02', ['valeur' => 3]));

        // Then la salle a ete prevenue une seule fois
        self::assertSame([$this->id], $this->fin->terminees());
    }

    public function testUnePartieInconnueEstIntrouvable(): void
    {
        $this->expectExceptionObject(PartieException::introuvable());
        ($this->handler)(new AppliquerActionCommand(ControlledUuidGenerator::identifiant(404), 'a1', 'ajouter', 'JOUEUR01', ['valeur' => 1]));
    }
}
