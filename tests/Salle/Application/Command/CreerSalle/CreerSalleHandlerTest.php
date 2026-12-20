<?php

declare(strict_types=1);

namespace App\Tests\Salle\Application\Command\CreerSalle;

use App\Salle\Application\Command\CreerSalle\CreerSalleCommand;
use App\Salle\Application\Command\CreerSalle\CreerSalleHandler;
use App\Salle\Domain\Exception\SalleException;
use App\Salle\Domain\Model\CodeSalle;
use App\Salle\Domain\Model\MembreId;
use App\Salle\Domain\Service\QuitterLaSalleCourante;
use App\Tests\Helper\Builder\SalleBuilder;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryRepository\SalleInMemoryRepository;
use App\Tests\Helper\Random\SeededRandomSource;
use App\Tests\Helper\Spy\ProlongationJoueurSpy;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class CreerSalleHandlerTest extends TestCase
{
    private SalleInMemoryRepository $salles;
    private ProlongationJoueurSpy $prolongation;

    protected function setUp(): void
    {
        $this->salles = new SalleInMemoryRepository();
        $this->prolongation = new ProlongationJoueurSpy();
    }

    public function testCreeUneSalleOuLeJoueurEstHoteEtProlongeLeJoueurJusquaSaFin(): void
    {
        // Given une horloge a midi et un alea rejouable
        $code = CodeSalle::tirer(new SeededRandomSource(1))->valeur();
        $joueur = ControlledUuidGenerator::identifiant(1);

        // When le joueur cree une salle avec un pseudo a lui
        $this->handler()(new CreerSalleCommand($joueur, '  Léa  '));

        // Then la salle porte le code tire, 8 h de vie, le joueur seul et hote
        $salle = $this->salles->lire($code);
        self::assertNotNull($salle);
        self::assertSame(['Léa'], $this->salles->pseudos($code));
        self::assertSame('Léa', $this->salles->hote($code));
        self::assertSame('2026-12-20T20:00:00+00:00', $salle->expireLe()->format(\DATE_ATOM));
        // ... et le joueur ne peut plus expirer avant sa salle
        self::assertEquals([[$joueur, $salle->expireLe()]], $this->prolongation->appels());
    }

    public function testLeJoueurQuitteAutomatiquementSonAncienneSalle(): void
    {
        // Given le joueur 1 hote d'une salle avec Bruno
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecCode('AAAAAA')->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build());

        // When le joueur 1 cree une autre salle
        $this->handler()(new CreerSalleCommand(ControlledUuidGenerator::identifiant(1), 'Lea'));

        // Then Bruno est reste, devenu hote, et le joueur 1 n'est que dans la nouvelle
        self::assertSame(['Bruno'], $this->salles->pseudos('AAAAAA'));
        self::assertSame('Bruno', $this->salles->hote('AAAAAA'));
        self::assertSame(2, $this->salles->nombreDeSalles());
    }

    public function testLAncienneSalleSeVideQuandLeJoueurEtaitSeul(): void
    {
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecCode('AAAAAA')->avecMembre(1, 'Lea')->build());

        $this->handler()(new CreerSalleCommand(ControlledUuidGenerator::identifiant(1), 'Lea'));

        self::assertNull($this->salles->lire('AAAAAA'));
        self::assertSame(1, $this->salles->nombreDeSalles());
    }

    public function testUnPseudoInvalideNeCreeRienEtNeProlongePersonne(): void
    {
        // Given une ancienne salle
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecCode('AAAAAA')->avecMembre(1, 'Lea')->build());

        // When le pseudo est refuse
        try {
            $this->handler()(new CreerSalleCommand(ControlledUuidGenerator::identifiant(1), 'a'));
            self::fail('PSEUDO_INVALIDE attendu.');
        } catch (SalleException $exception) {
            self::assertSame('PSEUDO_INVALIDE', $exception->codeErreur());
        }

        // Then rien n'a bouge
        self::assertSame(['Lea'], $this->salles->pseudos('AAAAAA'));
        self::assertSame(1, $this->salles->nombreDeSalles());
        self::assertSame([], $this->prolongation->appels());
    }

    public function testUnCodeDejaPrisEstRetireAuSortSuivant(): void
    {
        // Given une salle qui occupe le premier code que l'alea va tirer
        $premier = CodeSalle::tirer(new SeededRandomSource(1))->valeur();
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecCode($premier)->avecMembre(5, 'Eve')->build());
        $alea = new SeededRandomSource(1);
        CodeSalle::tirer($alea);
        $second = CodeSalle::tirer($alea)->valeur();

        // When un joueur cree une salle
        $this->handler()(new CreerSalleCommand(ControlledUuidGenerator::identifiant(1), 'Lea'));

        // Then elle prend le deuxieme code, la premiere salle est intacte
        self::assertSame(['Lea'], $this->salles->pseudos($second));
        self::assertSame(['Eve'], $this->salles->pseudos($premier));
    }

    public function testLaCreationEcritLArriveeDeLHoteAuJournalAvecUnIdentifiantPublic(): void
    {
        // When un joueur cree une salle
        $this->handler()(new CreerSalleCommand(ControlledUuidGenerator::identifiant(1), 'Lea'));

        // Then le journal commence par son arrivee, hote, sans uuid de joueur
        self::assertCount(1, $this->salles->codes());
        $evenements = $this->salles->evenements($this->salles->codes()[0]);
        self::assertCount(1, $evenements);
        self::assertSame('membre.arrive', $evenements[0]->type());
        $alea = new SeededRandomSource(1);
        CodeSalle::tirer($alea);
        $id = MembreId::tirer($alea)->valeur();
        self::assertSame(['membre' => ['id' => $id, 'pseudo' => 'Lea', 'estHote' => true]], $evenements[0]->donnees());
    }

    public function testSiAucunCodeNEstLibreLaCreationEchoueProprement(): void
    {
        $this->salles->refuserTousLesCodes();

        $this->expectException(\RuntimeException::class);
        $this->handler()(new CreerSalleCommand(ControlledUuidGenerator::identifiant(1), 'Lea'));
    }

    private function handler(): CreerSalleHandler
    {
        return new CreerSalleHandler(
            $this->salles,
            new QuitterLaSalleCourante($this->salles),
            $this->prolongation,
            new FrozenClock('2026-12-20T12:00:00+00:00'),
            new ControlledUuidGenerator(ControlledUuidGenerator::identifiant(100), ControlledUuidGenerator::identifiant(101), ControlledUuidGenerator::identifiant(102)),
            new SeededRandomSource(1),
        );
    }
}
