<?php

declare(strict_types=1);

namespace App\Tests\Salle\Domain\Model;

use App\Salle\Domain\Event\MembreArrive;
use App\Salle\Domain\Event\MembreParti;
use App\Salle\Domain\Event\MembreRenomme;
use App\Salle\Domain\Event\PartieLancee;
use App\Salle\Domain\Event\PartieTerminee;
use App\Salle\Domain\Exception\SalleException;
use App\Salle\Domain\Model\CodeSalle;
use App\Salle\Domain\Model\JoueurId;
use App\Salle\Domain\Model\MembreId;
use App\Salle\Domain\Model\Pseudo;
use App\Salle\Domain\Model\Salle;
use App\Salle\Domain\Model\SalleId;
use App\Tests\Helper\Builder\SalleBuilder;
use App\Tests\Helper\Random\SeededRandomSource;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class SalleTest extends TestCase
{
    private const MIDI = '2026-12-20T12:00:00+00:00';

    public function testUneSalleCreeeLeCreateurEstHoteEtElleVitHuitHeures(): void
    {
        // Given un joueur qui cree une salle a midi
        $maintenant = new \DateTimeImmutable(self::MIDI);

        // When la salle est creee
        $salle = Salle::creer(
            SalleId::depuis(ControlledUuidGenerator::identifiant(100)),
            CodeSalle::depuis('K7M2QX'),
            $this->joueur(1),
            MembreId::depuis('MEMBREAB'),
            Pseudo::depuis('Léa'),
            $maintenant,
        );

        // Then il est seul et hote, la capacite est 8, elle expire a 20 h exactement
        self::assertCount(1, $salle->membres());
        self::assertTrue($salle->membres()[0]->estHote());
        self::assertSame('Léa', $salle->membres()[0]->pseudo()->valeur());
        self::assertSame(8, $salle->capacite());
        self::assertSame('2026-12-20T20:00:00+00:00', $salle->expireLe()->format(\DATE_ATOM));
        self::assertFalse($salle->estExpiree(new \DateTimeImmutable('2026-12-20T19:59:59+00:00')));
        self::assertTrue($salle->estExpiree(new \DateTimeImmutable('2026-12-20T20:00:00+00:00')));
        self::assertFalse($salle->estVide());
    }

    public function testRejoindreAjouteLeJoueurALaFinSansEtreHote(): void
    {
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Léa')->build();

        $salle->rejoindre($this->joueur(2), Pseudo::depuis('Bruno'), MembreId::depuis(SalleBuilder::idMembre(2)), new \DateTimeImmutable('2026-12-20T12:05:00+00:00'));

        self::assertSame(['Léa', 'Bruno'], $this->pseudos($salle));
        self::assertTrue($salle->aMembre($this->joueur(2)));
        self::assertFalse($salle->membres()[1]->estHote());
        self::assertSame('2026-12-20T12:05:00+00:00', $salle->membres()[1]->rejointLe()->format(\DATE_ATOM));
    }

    public function testRejoindreEstIdempotentEtGardeLePseudoDOrigine(): void
    {
        // Given Bruno deja dans la salle
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Léa')->avecMembre(2, 'Bruno')->build();

        // When il « rejoint » a nouveau avec un autre pseudo
        $salle->rejoindre($this->joueur(2), Pseudo::depuis('Autre'), MembreId::depuis(SalleBuilder::idMembre(2)), new \DateTimeImmutable(self::MIDI));

        // Then rien ne change
        self::assertSame(['Léa', 'Bruno'], $this->pseudos($salle));
    }

    public function testUneSallePleineRefuseUnNouveauMaisAccueilleUnMembreQuiRevient(): void
    {
        // Given une salle de 8
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Léa')->pleine()->build();
        self::assertCount(8, $salle->membres());

        // When un 9e arrive
        try {
            $salle->rejoindre($this->joueur(9), Pseudo::depuis('Neuf'), MembreId::depuis(SalleBuilder::idMembre(9)), new \DateTimeImmutable(self::MIDI));
            self::fail('SALLE_PLEINE attendu.');
        } catch (SalleException $exception) {
            // Then SALLE_PLEINE, la salle est inchangee
            self::assertSame('SALLE_PLEINE', $exception->codeErreur());
        }
        self::assertCount(8, $salle->membres());

        // Et un membre qui revient n'est pas refuse
        $salle->rejoindre($this->joueur(3), Pseudo::depuis('Autre'), MembreId::depuis(SalleBuilder::idMembre(3)), new \DateTimeImmutable(self::MIDI));
        self::assertCount(8, $salle->membres());
    }

    public function testUnPseudoDejaPrisEstRefuseSansTenirCompteDeLaCasseNiDesAccents(): void
    {
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Léa')->build();

        foreach (['Léa', 'lea', 'LÉA', "Le\u{0301}a"] as $ecriture) {
            try {
                $salle->rejoindre($this->joueur(2), Pseudo::depuis($ecriture), MembreId::depuis(SalleBuilder::idMembre(2)), new \DateTimeImmutable(self::MIDI));
                self::fail('PSEUDO_DEJA_PRIS attendu pour '.$ecriture);
            } catch (SalleException $exception) {
                self::assertSame('PSEUDO_DEJA_PRIS', $exception->codeErreur(), $ecriture);
            }
        }
        self::assertSame(['Léa'], $this->pseudos($salle));

        // Un autre pseudo passe
        $salle->rejoindre($this->joueur(2), Pseudo::depuis('Léa2'), MembreId::depuis(SalleBuilder::idMembre(2)), new \DateTimeImmutable(self::MIDI));
        self::assertSame(['Léa', 'Léa2'], $this->pseudos($salle));
    }

    public function testSallePleineEtPseudoPrisDonnentSallePleine(): void
    {
        // Given une salle de 8 ou « Lea » est pris
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->pleine()->build();

        // When un 9e arrive avec ce pseudo : changer de pseudo ne servirait a rien
        try {
            $salle->rejoindre($this->joueur(9), Pseudo::depuis('lea'), MembreId::depuis(SalleBuilder::idMembre(9)), new \DateTimeImmutable(self::MIDI));
            self::fail('SALLE_PLEINE attendu.');
        } catch (SalleException $exception) {
            self::assertSame('SALLE_PLEINE', $exception->codeErreur());
        }
    }

    public function testQuandLHotePartLePlusAncienDevientHote(): void
    {
        // Given Lea (hote), Bruno puis Chloe
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->avecMembre(3, 'Chloe')->build();

        // When l'hote part
        $salle->quitter($this->joueur(1));

        // Then Bruno (arrive avant Chloe) est hote, et lui seul
        self::assertSame(['Bruno', 'Chloe'], $this->pseudos($salle));
        self::assertSame([true, false], array_map(static fn ($membre): bool => $membre->estHote(), $salle->membres()));
    }

    public function testQuandUnMembreOrdinairePartLHoteNeChangePas(): void
    {
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build();

        $salle->quitter($this->joueur(2));

        self::assertSame(['Lea'], $this->pseudos($salle));
        self::assertTrue($salle->membres()[0]->estHote());
    }

    public function testQuitterSansEtreMembreNeChangeRienEtLeDernierVideLaSalle(): void
    {
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build();

        $salle->quitter($this->joueur(5));
        self::assertSame(['Lea'], $this->pseudos($salle));
        self::assertFalse($salle->estVide());

        $salle->quitter($this->joueur(1));
        self::assertTrue($salle->estVide());
    }

    public function testChargerRestitueLEtatEnregistre(): void
    {
        $salle = SalleBuilder::uneSalle()->avecId(7)->avecCode('ABCDEF')->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build();

        self::assertSame(ControlledUuidGenerator::identifiant(7), $salle->id()->valeur());
        self::assertSame('ABCDEF', $salle->code()->valeur());
        self::assertSame(self::MIDI, $salle->creeLe()->format(\DATE_ATOM));
        self::assertSame(['Lea', 'Bruno'], $this->pseudos($salle));
    }

    public function testUnIdentifiantDeSalleOuDeJoueurDoitEtreUnUuidV7(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SalleId::depuis('pas-un-uuid');
    }

    public function testUnIdentifiantDeJoueurDoitEtreUnUuidV7(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        JoueurId::depuis("018f0000-0000-7000-8000-000000000001\n");
    }

    public function testUnMembreChangeDePseudoEtGardeSaPlaceEtSonRang(): void
    {
        // Given Lea (hote), Bruno, Chloe
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->avecMembre(3, 'Chloe')->build();

        // When Bruno se renomme
        $salle->renommer($this->joueur(2), Pseudo::depuis('  Bruno le grand '));

        // Then il garde sa place (milieu), son heure d'arrivee, et ni l'hote ni les autres ne bougent
        self::assertSame(['Lea', 'Bruno le grand', 'Chloe'], $this->pseudos($salle));
        self::assertSame([true, false, false], array_map(static fn ($membre): bool => $membre->estHote(), $salle->membres()));
        self::assertSame('2026-12-20T12:01:00+00:00', $salle->membres()[1]->rejointLe()->format(\DATE_ATOM));
    }

    public function testUnMembreNePeutPasPrendreLePseudoDUnAutreMaisPeutChangerSaCasse(): void
    {
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build();

        // Then un pseudo equivalent a celui de Lea est refuse (casse, accents), et la salle est inchangee
        foreach (['lea', 'LÉA', "Le\u{0301}a"] as $ecriture) {
            try {
                $salle->renommer($this->joueur(2), Pseudo::depuis($ecriture));
                self::fail('PSEUDO_DEJA_PRIS attendu pour '.$ecriture);
            } catch (SalleException $exception) {
                self::assertSame('PSEUDO_DEJA_PRIS', $exception->codeErreur(), $ecriture);
            }
        }
        self::assertSame(['Lea', 'Bruno'], $this->pseudos($salle));

        // Mais Bruno peut se reecrire « BRUNO » (il ne se concurrence pas lui-meme)
        $salle->renommer($this->joueur(2), Pseudo::depuis('BRUNO'));
        self::assertSame(['Lea', 'BRUNO'], $this->pseudos($salle));
    }

    public function testRenommerQuiNEstPasMembreNeChangeRien(): void
    {
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build();

        $salle->renommer($this->joueur(9), Pseudo::depuis('Intrus'));

        self::assertSame(['Lea'], $this->pseudos($salle));
    }

    public function testCreerLeveLArriveeDeLHote(): void
    {
        // When Lea cree la salle
        $salle = Salle::creer(
            SalleId::depuis(ControlledUuidGenerator::identifiant(100)),
            CodeSalle::depuis('K7M2QX'),
            $this->joueur(1),
            MembreId::depuis('MEMBREAB'),
            Pseudo::depuis('Léa'),
            new \DateTimeImmutable(self::MIDI),
        );

        // Then le premier evenement de la salle est son arrivee, avec l'identifiant public et sans uuid de joueur
        $evenements = $salle->tirerEvenements();
        self::assertCount(1, $evenements);
        self::assertInstanceOf(MembreArrive::class, $evenements[0]);
        self::assertSame('membre.arrive', $evenements[0]->type());
        self::assertSame(['membre' => ['id' => 'MEMBREAB', 'pseudo' => 'Léa', 'estHote' => true]], $evenements[0]->donnees());
        self::assertSame('MEMBREAB', $salle->membres()[0]->id()->valeur());
    }

    public function testChaqueChangementLeveUnEvenementDansLOrdreEtTirerLesVide(): void
    {
        // Given Lea (hote) et Bruno, rien en attente apres chargement
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build();
        self::assertSame([], $salle->tirerEvenements());

        // When Chloe arrive, Bruno se renomme, puis l'hote part
        $salle->rejoindre($this->joueur(3), Pseudo::depuis('Chloe'), MembreId::depuis(SalleBuilder::idMembre(3)), new \DateTimeImmutable(self::MIDI));
        $salle->renommer($this->joueur(2), Pseudo::depuis('Bruno le grand'));
        $salle->quitter($this->joueur(1));

        // Then trois evenements, dans l'ordre ; le depart de l'hote designe son successeur
        $evenements = $salle->tirerEvenements();
        self::assertSame(['membre.arrive', 'membre.renomme', 'membre.parti'], array_map(static fn ($e): string => $e->type(), $evenements));
        self::assertSame(['membre' => ['id' => 'MEMBREAD', 'pseudo' => 'Chloe', 'estHote' => false]], $evenements[0]->donnees());
        self::assertInstanceOf(MembreRenomme::class, $evenements[1]);
        self::assertSame(['membreId' => 'MEMBREAC', 'pseudo' => 'Bruno le grand'], $evenements[1]->donnees());
        self::assertInstanceOf(MembreParti::class, $evenements[2]);
        self::assertSame(['membreId' => 'MEMBREAB', 'nouvelHoteId' => 'MEMBREAC'], $evenements[2]->donnees());
        self::assertSame([], $salle->tirerEvenements(), 'un evenement ne sort qu\'une fois');
    }

    public function testLeDepartDUnMembreOrdinaireNeDesigneAucunNouvelHote(): void
    {
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build();

        $salle->quitter($this->joueur(2));

        self::assertSame([['membreId' => 'MEMBREAC', 'nouvelHoteId' => null]], array_map(static fn ($e): array => $e->donnees(), $salle->tirerEvenements()));
    }

    public function testRienNeSePasseRienNEstLeve(): void
    {
        // Given Lea et Bruno
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build();

        // When : retour d'un membre (idempotent), un inconnu qui part ou se renomme, un pseudo identique lettre pour lettre
        $salle->rejoindre($this->joueur(2), Pseudo::depuis('Autre'), MembreId::depuis(SalleBuilder::idMembre(9)), new \DateTimeImmutable(self::MIDI));
        $salle->quitter($this->joueur(7));
        $salle->renommer($this->joueur(7), Pseudo::depuis('Intrus'));
        $salle->renommer($this->joueur(2), Pseudo::depuis('Bruno'));

        // Then aucun evenement
        self::assertSame([], $salle->tirerEvenements());
    }

    public function testUnIdentifiantPublicTireVientDeLAlphabetDesCodesEtUnIdentifiantMalFormeEstRefuse(): void
    {
        $alea = new SeededRandomSource(7);
        $tire = MembreId::tirer($alea);

        self::assertMatchesRegularExpression('/^[ABCDEFGHJKMNPQRSTUVWXYZ2-9]{8}$/D', $tire->valeur());
        self::assertTrue($tire->estLe(MembreId::depuis($tire->valeur())));
        self::assertFalse($tire->estLe(MembreId::tirer($alea)));
        foreach (['', 'abcdefgh', 'MEMBRE01', 'MEMBREA', "MEMBREAB\n"] as $faux) {
            try {
                MembreId::depuis($faux);
                self::fail('Identifiant refuse attendu pour '.var_export($faux, true));
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testLHoteLanceUnePartieEtLesJoueursSontLesMembresDansLOrdre(): void
    {
        // Given une salle de deux, sans partie
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build();
        $avant = $salle->partie();
        self::assertNull($avant);

        // When l'hote lance une partie
        $joueurs = $salle->lancerPartie($this->joueur(1), 'dessine-des-mots', ControlledUuidGenerator::identifiant(9));

        // Then les joueurs sont les identifiants publics des membres, la salle retient la partie, et l'evenement ne porte aucun uuid de joueur
        self::assertSame(['MEMBREAB', 'MEMBREAC'], $joueurs);
        $partie = $salle->partie();
        self::assertNotNull($partie);
        self::assertSame(['dessine-des-mots', ControlledUuidGenerator::identifiant(9)], [$partie->jeu, $partie->id]);
        $evenements = $salle->tirerEvenements();
        self::assertCount(1, $evenements);
        self::assertInstanceOf(PartieLancee::class, $evenements[0]);
        self::assertSame('partie.lancee', $evenements[0]->type());
        self::assertSame(['jeu' => 'dessine-des-mots', 'partieId' => ControlledUuidGenerator::identifiant(9)], $evenements[0]->donnees());
    }

    public function testSeulLHoteLanceEtSeulementSiAucunePartieNEstEnCours(): void
    {
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build();

        foreach ([[2, 'PAS_HOTE'], [7, 'PAS_DANS_LA_SALLE']] as [$numero, $code]) {
            try {
                $salle->lancerPartie($this->joueur($numero), 'dessine-des-mots', ControlledUuidGenerator::identifiant(9));
                self::fail($code.' attendu.');
            } catch (SalleException $refus) {
                self::assertSame($code, $refus->codeErreur());
            }
        }
        $sansPartie = $salle->partie();
        self::assertNull($sansPartie);
        self::assertSame([], $salle->tirerEvenements());

        // Et une seconde partie est refusee, la premiere restant
        $salle->lancerPartie($this->joueur(1), 'dessine-des-mots', ControlledUuidGenerator::identifiant(9));
        try {
            $salle->lancerPartie($this->joueur(1), 'dessine-des-mots', ControlledUuidGenerator::identifiant(10));
            self::fail('PARTIE_EN_COURS attendu.');
        } catch (SalleException $refus) {
            self::assertSame('PARTIE_EN_COURS', $refus->codeErreur());
        }
        $gardee = $salle->partie();
        self::assertNotNull($gardee);
        self::assertSame(ControlledUuidGenerator::identifiant(9), $gardee->id);
    }

    public function testLaPartieTermineeLibereLaSalleEtSeulCelleDeLaSalleCompte(): void
    {
        // Given une salle qui joue la partie 9
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->avecPartie('dessine-des-mots', 9)->build();

        // When on termine une autre partie : rien
        self::assertFalse($salle->terminerPartie(ControlledUuidGenerator::identifiant(10)));
        self::assertSame([], $salle->tirerEvenements());
        self::assertNotNull($salle->partie());

        // When on termine la bonne : la salle est libre, et un evenement le dit
        self::assertTrue($salle->terminerPartie(ControlledUuidGenerator::identifiant(9)));
        self::assertNull($salle->partie());
        $evenements = $salle->tirerEvenements();
        self::assertCount(1, $evenements);
        self::assertInstanceOf(PartieTerminee::class, $evenements[0]);
        self::assertSame(['partieId' => ControlledUuidGenerator::identifiant(9)], $evenements[0]->donnees());

        // Et la meme fin dite encore ne fait rien
        self::assertFalse($salle->terminerPartie(ControlledUuidGenerator::identifiant(9)));
    }

    public function testLIdentifiantPublicDUnMembreVientDeSonJoueur(): void
    {
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build();

        self::assertSame('MEMBREAC', $salle->idDuMembre($this->joueur(2))?->valeur());
        self::assertNull($salle->idDuMembre($this->joueur(7)));
    }

    private function joueur(int $numero): JoueurId
    {
        return JoueurId::depuis(ControlledUuidGenerator::identifiant($numero));
    }

    /** @return list<string> */
    private function pseudos(Salle $salle): array
    {
        return array_map(static fn ($membre): string => $membre->pseudo()->valeur(), $salle->membres());
    }
}
