<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Application\Command\QuitterPartie;

use App\Jeu\Application\Command\QuitterPartie\QuitterPartieCommand;
use App\Jeu\Application\Command\QuitterPartie\QuitterPartieHandler;
use App\Jeu\Application\Service\ApplicateurDAction;
use App\Jeu\Domain\Jeux\DessineDesMots\DessineDesMotsRegles;
use App\Jeu\Domain\Model\Partie;
use App\Jeu\Domain\Model\PartieId;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryRepository\PartieInMemoryRepository;
use App\Tests\Helper\Jeu\CatalogueDesJeuxFixe;
use App\Tests\Helper\Jeu\DictionnaireEnMemoire;
use App\Tests\Helper\Jeu\EcouteurDEvenementsEspion;
use App\Tests\Helper\Jeu\FinDePartieEspion;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class QuitterPartieHandlerTest extends TestCase
{
    private PartieInMemoryRepository $parties;
    private FinDePartieEspion $fin;
    private QuitterPartieHandler $handler;
    private DessineDesMotsRegles $regles;
    private string $id;

    protected function setUp(): void
    {
        $this->id = ControlledUuidGenerator::identifiant(9);
        $horloge = new FrozenClock('2026-12-20T12:00:00+00:00');
        $this->regles = new DessineDesMotsRegles(new DictionnaireEnMemoire(['abricot' => 1, 'bouteille' => 1, 'cerisier' => 1]));
        $this->parties = new PartieInMemoryRepository();
        $this->fin = new FinDePartieEspion();
        $this->handler = new QuitterPartieHandler(new ApplicateurDAction(new CatalogueDesJeuxFixe($this->regles), $this->parties, $horloge, $this->fin, new EcouteurDEvenementsEspion()));
        $this->parties->enregistrer(Partie::creer(PartieId::depuis($this->id), $this->regles, ['MEMBREAB', 'MEMBREAC', 'MEMBREAD'], 5, $horloge->maintenant()));
    }

    public function testUnJoueurQuiPartNEstPlusDansLaPartieQuiContinueAVecLesAutres(): void
    {
        // When le deuxieme joueur part
        ($this->handler)(new QuitterPartieCommand($this->id, 'MEMBREAC'));

        // Then il n'est plus aux joueurs de la partie, qui continue (deux restent)
        $partie = $this->parties->trouver(PartieId::depuis($this->id));
        self::assertNotNull($partie);
        self::assertSame(['MEMBREAB', 'MEMBREAD'], $partie->etat()['joueurs']);
        self::assertFalse($partie->estTerminee());
        self::assertSame([], $this->fin->terminees());
    }

    public function testLeDepartDuDernierAdversaireTermineLaPartieEtPreventLaSalle(): void
    {
        ($this->handler)(new QuitterPartieCommand($this->id, 'MEMBREAC'));
        ($this->handler)(new QuitterPartieCommand($this->id, 'MEMBREAD'));

        $partie = $this->parties->trouver(PartieId::depuis($this->id));
        self::assertNotNull($partie);
        self::assertTrue($partie->estTerminee());
        self::assertSame([$this->id], $this->fin->terminees());
    }

    public function testQuitterEstSansReprocheEtRejouableSansEffet(): void
    {
        // Un spectateur (arrive apres le lancement), un inconnu, une partie inconnue, le meme depart deux fois : jamais d'erreur
        ($this->handler)(new QuitterPartieCommand($this->id, 'SPECTATE'));
        ($this->handler)(new QuitterPartieCommand(ControlledUuidGenerator::identifiant(404), 'MEMBREAB'));
        ($this->handler)(new QuitterPartieCommand($this->id, 'MEMBREAC'));
        ($this->handler)(new QuitterPartieCommand($this->id, 'MEMBREAC'));

        $partie = $this->parties->trouver(PartieId::depuis($this->id));
        self::assertNotNull($partie);
        self::assertSame(1, $partie->seq());
    }

    public function testQuitterUnePartieFinieNeFaitPasDErreur(): void
    {
        ($this->handler)(new QuitterPartieCommand($this->id, 'MEMBREAC'));
        ($this->handler)(new QuitterPartieCommand($this->id, 'MEMBREAD'));

        ($this->handler)(new QuitterPartieCommand($this->id, 'MEMBREAB'));

        self::assertSame([$this->id], $this->fin->terminees());
    }
}
