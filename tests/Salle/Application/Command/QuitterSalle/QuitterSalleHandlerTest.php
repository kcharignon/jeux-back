<?php

declare(strict_types=1);

namespace App\Tests\Salle\Application\Command\QuitterSalle;

use App\Salle\Application\Command\QuitterSalle\QuitterSalleCommand;
use App\Salle\Application\Command\QuitterSalle\QuitterSalleHandler;
use App\Tests\Helper\Builder\SalleBuilder;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryRepository\SalleInMemoryRepository;
use App\Tests\Helper\Jeu\DepartDePartieEspion;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class QuitterSalleHandlerTest extends TestCase
{
    private SalleInMemoryRepository $salles;
    private FrozenClock $horloge;
    private DepartDePartieEspion $departs;

    protected function setUp(): void
    {
        $this->salles = new SalleInMemoryRepository();
        $this->horloge = new FrozenClock('2026-12-20T12:00:00+00:00');
        $this->departs = new DepartDePartieEspion($this->salles);
    }

    public function testLeDepartDeLHoteEstAuJournalAvecSonSuccesseur(): void
    {
        // Given Lea (hote) et Bruno
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build());

        // When Lea quitte
        $this->quitter('K7M2QX', 1);

        // Then le journal designe Bruno comme nouvel hote, par identifiants publics
        $evenements = $this->salles->evenements('K7M2QX');
        self::assertSame(['membre.parti'], array_map(static fn ($e): string => $e->type(), $evenements));
        self::assertSame(['membreId' => 'MEMBREAB', 'nouvelHoteId' => 'MEMBREAC'], $evenements[0]->donnees());
    }

    public function testUnMembreOrdinairePartEtLaSalleResteAvecLeMemeHote(): void
    {
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build());

        $this->quitter('k7m2qx', 2);

        self::assertSame(['Lea'], $this->salles->pseudos('K7M2QX'));
        self::assertSame('Lea', $this->salles->hote('K7M2QX'));
    }

    public function testQuandLHotePartLePlusAncienDevientHote(): void
    {
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->avecMembre(3, 'Chloe')->build());

        $this->quitter('K7M2QX', 1);

        self::assertSame(['Bruno', 'Chloe'], $this->salles->pseudos('K7M2QX'));
        self::assertSame('Bruno', $this->salles->hote('K7M2QX'));
    }

    public function testLeDernierQuiPartSupprimeLaSalle(): void
    {
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());

        $this->quitter('K7M2QX', 1);

        self::assertSame(0, $this->salles->nombreDeSalles());
    }

    public function testQuitterEstSansReprocheDansTousLesCasLimites(): void
    {
        // Given une salle de Lea
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());
        $avant = $this->salles->nombreDEnregistrements();

        // When un non-membre, un code inconnu, un code mal forme quittent : aucune erreur, rien ne change
        $this->quitter('K7M2QX', 9);
        $this->quitter('ZZZZZZ', 1);
        $this->quitter('pas un code', 1);

        // Then
        self::assertSame(['Lea'], $this->salles->pseudos('K7M2QX'));
        self::assertSame($avant, $this->salles->nombreDEnregistrements());
    }

    public function testQuitterUneSalleExpireeNeFaitPasDErreur(): void
    {
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());
        $this->horloge->avancerDe('9 hours');

        $this->quitter('K7M2QX', 1);

        $this->addToAssertionCount(1);
    }

    public function testQuitterPendantUnePartiePrevientLeJeuApresLEcritureDeLaSalle(): void
    {
        // Given une salle qui joue la partie 9
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->avecPartie('dessine-des-mots', 9)->build());

        // When Bruno quitte
        $this->quitter('K7M2QX', 2);

        // Then le jeu apprend le depart de MEMBREAC (identifiant public), et la salle etait deja sans lui
        self::assertSame(
            [['partieId' => ControlledUuidGenerator::identifiant(9), 'membreId' => 'MEMBREAC', 'pseudosDeLaSalle' => ['Lea']]],
            $this->departs->departs(),
        );
    }

    public function testLeDernierQuiPartPendantUnePartiePrevientAussiLeJeu(): void
    {
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecPartie('dessine-des-mots', 9)->build());

        $this->quitter('K7M2QX', 1);

        self::assertSame(0, $this->salles->nombreDeSalles());
        self::assertSame([ControlledUuidGenerator::identifiant(9)], array_column($this->departs->departs(), 'partieId'));
    }

    public function testSansPartieOuSansEtreMembreLeJeuNEstPasPrevenu(): void
    {
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build());
        $this->quitter('K7M2QX', 2);

        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecCode('ZZ7M2Q')->avecMembre(3, 'Chloe')->avecPartie('dessine-des-mots', 8)->build());
        $this->quitter('ZZ7M2Q', 9);

        self::assertSame([], $this->departs->departs());
    }

    private function quitter(string $code, int $joueur): void
    {
        (new QuitterSalleHandler($this->salles, $this->departs, $this->horloge))(new QuitterSalleCommand($code, ControlledUuidGenerator::identifiant($joueur)));
    }
}
