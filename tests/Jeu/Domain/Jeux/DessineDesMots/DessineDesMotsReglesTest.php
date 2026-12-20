<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Domain\Jeux\DessineDesMots;

use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Domain\Jeux\DessineDesMots\DessineDesMotsRegles;
use App\Jeu\Domain\Model\Action;
use App\Jeu\Domain\Model\EvenementDeJeu;
use App\Jeu\Domain\Model\Transition;
use App\Jeu\Domain\Service\AleaDeGraine;
use App\Tests\Helper\Jeu\DictionnaireEnMemoire;
use PHPUnit\Framework\TestCase;

/** Les regles de « Dessine des mots », une a une (le contrat commun est dans `DessineDesMotsContratTest`). */
final class DessineDesMotsReglesTest extends TestCase
{
    private const DEBUT = '2026-12-20T20:00:00+00:00';

    private DessineDesMotsRegles $regles;
    /** @var array<string, mixed> */
    private array $etat = [];
    /** @var list<EvenementDeJeu> */
    private array $evenements = [];
    private int $instantMs = 0;
    private int $etape = 0;

    protected function setUp(): void
    {
        $this->regles = new DessineDesMotsRegles(new DictionnaireEnMemoire(array_fill_keys(DessineDesMotsContratTest::MOTS, 1)));
        $this->instantMs = (int) (new \DateTimeImmutable(self::DEBUT))->format('U') * 1000;
    }

    public function testLaPartieCommenceParLeChoixDuPremierArrive(): void
    {
        // When quatre joueurs commencent
        $this->commencer(['A', 'B', 'C', 'D']);

        // Then le premier dessine, trois mots distincts lui sont proposes, il a 15 s
        self::assertSame(['choix', 'A', 0], [$this->etat['phase'], $this->etat['dessinateur'], $this->etat['manche']]);
        self::assertCount(3, array_unique($this->propositions()));
        self::assertSame($this->instantMs + 15_000, $this->etat['echeanceMs']);
        self::assertSame('2026-12-20T20:00:15+00:00', $this->regles->echeance($this->etat)?->format(\DATE_ATOM));

        // Et on l'annonce a tous (public), et les mots a lui seul (prive)
        self::assertSame(['manche.commence', 'mots.proposes'], array_map(static fn (EvenementDeJeu $e): string => $e->type, $this->evenements));
        self::assertNull($this->evenements[0]->destinataire);
        self::assertSame('A', $this->evenements[1]->destinataire);
        self::assertSame(['manche' => 1, 'manches' => 4, 'dessinateur' => 'A', 'echeanceMs' => $this->instantMs + 15_000], $this->evenements[0]->donnees);
    }

    public function testLEcheanceGardeLaMilliseconde(): void
    {
        $this->instantMs += 250;
        $this->commencer(['A', 'B']);

        self::assertSame('2026-12-20T20:00:15.250+00:00', $this->regles->echeance($this->etat)?->format('Y-m-d\TH:i:s.vP'));
    }

    public function testLeDessinateurChoisitUnDesTroisMots(): void
    {
        $this->commencer(['A', 'B']);
        $mot = $this->propositions()[2];

        $this->jouer(new Action('c1', 'choisir_mot', 'A', ['mot' => $mot]));

        self::assertSame(['dessin', $mot, []], [$this->etat['phase'], $this->etat['mot'], $this->etat['propositions']]);
        self::assertSame($this->instantMs + 30_000, $this->etat['echeanceMs']);
        // Le choix est prive au dessinateur et dit qu'il est volontaire (le poids du mot monte) ; l'indice, lui, est public
        self::assertSame(['mot.choisi', 'phase.dessin'], array_map(static fn (EvenementDeJeu $e): string => $e->type, $this->evenements));
        self::assertSame(['A', ['mot' => $mot, 'automatique' => false]], [$this->evenements[0]->destinataire, $this->evenements[0]->donnees]);
        self::assertNull($this->evenements[1]->destinataire);
        self::assertSame(str_repeat('_', mb_strlen($mot)), $this->evenements[1]->donnees['indice']);
    }

    public function testLIndiceGardeLeTraitDUnion(): void
    {
        $regles = new DessineDesMotsRegles(new DictionnaireEnMemoire(['jet-ski' => 1, 'élève' => 1, 'arc-en-ciel' => 1]));
        $transition = $regles->etatInitial(['A', 'B'], new AleaDeGraine(1, 0), new \DateTimeImmutable(self::DEBUT));
        $choix = $regles->appliquer($transition->etat, new Action('c', 'choisir_mot', 'A', ['mot' => 'jet-ski']), new AleaDeGraine(1, 1), new \DateTimeImmutable(self::DEBUT));

        self::assertSame('___-___', $choix->evenements[1]->donnees['indice']);
        self::assertSame('___-___', $regles->vuePour($choix->etat, 'B')['indice']);
    }

    public function testSeulLeDessinateurChoisitEtSeulementParmiLesTroisMots(): void
    {
        $this->commencer(['A', 'B']);

        $this->refuse(new Action('c1', 'choisir_mot', 'B', ['mot' => $this->propositions()[0]]));
        $this->refuse(new Action('c2', 'choisir_mot', 'A', ['mot' => 'licorne']));
        $this->refuse(new Action('c3', 'choisir_mot', 'A', ['mot' => 12]));
        $this->refuse(new Action('c4', 'choisir_mot', 'A', []));
        $this->refuse(new Action('c5', 'action_inconnue', 'A', []));
    }

    public function testSansChoixLePremierMotEstPrisDOfficeApresLeDelai(): void
    {
        $this->commencer(['A', 'B']);
        $premier = $this->propositions()[0];

        // Avant l'echeance, ou de la part d'un joueur : refuse
        $this->refuse(Action::systeme('t0', 'temps_ecoule'));
        $this->instantMs += 15_000;
        $this->refuse(new Action('t1', 'temps_ecoule', 'A'));

        // Passe le delai, le serveur prend le premier mot, et le dit (automatique : le poids ne monte pas)
        $this->jouer(Action::systeme('t2', 'temps_ecoule'));

        self::assertSame(['dessin', $premier], [$this->etat['phase'], $this->etat['mot']]);
        self::assertSame(['mot' => $premier, 'automatique' => true], $this->evenements[0]->donnees);
    }

    public function testDevinerSansCasseSansAccentSansTraitDUnion(): void
    {
        $regles = new DessineDesMotsRegles(new DictionnaireEnMemoire(['jet-ski' => 1, 'cœur' => 1, 'abricot' => 1]));
        foreach (['Jet Ski', 'JETSKI', 'jet-ski', ' jetski '] as $essai) {
            $etat = $regles->appliquer(
                $regles->appliquer($regles->etatInitial(['A', 'B'], new AleaDeGraine(1, 0), new \DateTimeImmutable(self::DEBUT))->etat, new Action('c', 'choisir_mot', 'A', ['mot' => 'jet-ski']), new AleaDeGraine(1, 1), new \DateTimeImmutable(self::DEBUT))->etat,
                new Action('g', 'deviner', 'B', ['texte' => $essai]),
                new AleaDeGraine(1, 2),
                new \DateTimeImmutable(self::DEBUT),
            );
            self::assertSame('revelation', $etat->etat['phase'], $essai);
        }
    }

    public function testUnMauvaisEssaiNEstVuQueDeSonAuteur(): void
    {
        // Given un dessin en cours entre A (dessinateur), B, C, D
        $this->demarrerLeDessin(['A', 'B', 'C', 'D'], 1);

        // When B se trompe
        $this->jouer(new Action('g1', 'deviner', 'B', ['texte' => 'pas ça']));

        // Then seul B recoit le verdict ; rien de public ; B retrouve son essai dans sa vue, C et A non
        self::assertCount(1, $this->evenements);
        self::assertSame(['tentative.resultat', 'B', ['texte' => 'pas ça', 'trouve' => false]], [$this->evenements[0]->type, $this->evenements[0]->destinataire, $this->evenements[0]->donnees]);
        self::assertSame([['texte' => 'pas ça', 'trouve' => false]], $this->vue('B')['mesTentatives']);
        self::assertSame([], $this->vue('C')['mesTentatives']);
        self::assertSame([], $this->vue('A')['mesTentatives']);
        self::assertSame('dessin', $this->etat['phase']);
    }

    public function testLExempleDeLaRegleTroisDevineursQuatreJoueurs(): void
    {
        // Given 4 joueurs, le dessin commence
        $this->demarrerLeDessin(['A', 'B', 'C', 'D'], 1);
        $mot = $this->mot();
        $debut = $this->instantMs;

        // When B trouve a 3 s, C a 12 s, D a 27 s
        foreach ([['B', 3_000], ['C', 12_000], ['D', 27_000]] as [$joueur, $ms]) {
            $this->instantMs = $debut + $ms;
            $this->jouer(new Action('g'.$joueur, 'deviner', $joueur, ['texte' => $mot]));
        }

        // Then tous ont trouve : revelation, 92 + 68 + 28 pour les devineurs et 94 pour le dessinateur
        self::assertSame('revelation', $this->etat['phase']);
        self::assertSame(['B' => 92, 'C' => 68, 'D' => 28, 'A' => 94], $this->etat['pointsDeLaManche']);
        self::assertSame(['A' => 94, 'B' => 92, 'C' => 68, 'D' => 28], $this->etat['scores']);
        $revelation = $this->evenements[count($this->evenements) - 1];
        self::assertSame('manche.revelation', $revelation->type);
        self::assertNull($revelation->destinataire);
        self::assertSame($mot, $revelation->donnees['mot']);
        self::assertSame($this->instantMs + 6_000, $this->etat['echeanceMs']);
    }

    public function testLesPointsDeLaMancheNeSontPasVisiblesAvantLaRevelationMaisQuiATrouveLEst(): void
    {
        $this->demarrerLeDessin(['A', 'B', 'C'], 1);

        $this->jouer(new Action('g1', 'deviner', 'B', ['texte' => $this->mot()]));

        // C voit que B a trouve, sans le mot ni les points ; les scores restent ceux d'avant la manche
        self::assertSame('joueur.a_trouve', $this->evenements[1]->type);
        self::assertNull($this->evenements[1]->destinataire);
        self::assertSame(['joueur' => 'B'], $this->evenements[1]->donnees);
        $vue = $this->vue('C');
        self::assertSame([['id' => 'A', 'points' => 0, 'aTrouve' => false], ['id' => 'B', 'points' => 0, 'aTrouve' => true], ['id' => 'C', 'points' => 0, 'aTrouve' => false]], $vue['joueurs']);
        self::assertNull($vue['mot']);
        self::assertNull($vue['points']);
    }

    public function testQuiATrouveNeProposePlusEtLeDessinateurNeDevinePas(): void
    {
        $this->demarrerLeDessin(['A', 'B', 'C'], 1);
        $this->jouer(new Action('g1', 'deviner', 'B', ['texte' => $this->mot()]));

        $this->refuse(new Action('g2', 'deviner', 'B', ['texte' => 'encore']));
        $this->refuseAvecCode('PAS_DEVINEUR', new Action('g3', 'deviner', 'A', ['texte' => 'abricot']));
        $this->refuse(new Action('g4', 'deviner', 'C', ['texte' => '   ']));
        $this->refuse(new Action('g5', 'deviner', 'C', ['texte' => str_repeat('a', 61)]));
        $this->refuse(new Action('g6', 'deviner', 'C', ['texte' => 12]));
        $this->refuse(new Action('g7', 'deviner', 'C', []));
    }

    public function testPasPlusDeCentEssaisParManche(): void
    {
        $this->demarrerLeDessin(['A', 'B'], 1);
        for ($i = 0; $i < 100; ++$i) {
            $this->jouer(new Action('g'.$i, 'deviner', 'B', ['texte' => 'faux'.$i]));
        }

        $this->refuse(new Action('trop', 'deviner', 'B', ['texte' => 'faux']));
    }

    public function testSansPersonneQuiTrouveLeTempsEcouleRevelePourZeroPoint(): void
    {
        $this->demarrerLeDessin(['A', 'B', 'C'], 1);

        $this->instantMs += 30_000;
        $this->jouer(Action::systeme('t', 'temps_ecoule'));

        self::assertSame(['revelation', ['A' => 0]], [$this->etat['phase'], $this->etat['pointsDeLaManche']]);
    }

    public function testApresLaRevelationLaMancheSuivanteCommenceAvecLeJoueurSuivant(): void
    {
        $this->demarrerLeDessin(['A', 'B', 'C'], 1);
        $this->instantMs += 30_000;
        $this->jouer(Action::systeme('t1', 'temps_ecoule'));

        $this->instantMs += 6_000;
        $this->jouer(Action::systeme('t2', 'temps_ecoule'));

        // B dessine a son tour, avec de nouveaux mots et un dessin vierge
        self::assertSame(['choix', 'B', 1, [], []], [$this->etat['phase'], $this->etat['dessinateur'], $this->etat['manche'], $this->etat['dessin'], $this->etat['trouves']]);
        self::assertSame('B', $this->evenements[1]->destinataire);
        self::assertSame(2, $this->evenements[0]->donnees['manche']);
    }

    public function testChacunDessineUneFoisPuisLaPartieSeTermineSurLeClassement(): void
    {
        // Given deux joueurs ; A et B se font deviner chacun leur tour (B trouve a 6 s, A a 12 s)
        $this->demarrerLeDessin(['A', 'B'], 1);
        $this->instantMs += 6_000;
        $this->jouer(new Action('g1', 'deviner', 'B', ['texte' => $this->mot()]));
        $this->instantMs += 6_000;
        $this->jouer(Action::systeme('t1', 'temps_ecoule'));
        $this->jouer(new Action('c2', 'choisir_mot', 'B', ['mot' => $this->propositions()[0]]));
        $this->instantMs += 12_000;
        $this->jouer(new Action('g2', 'deviner', 'A', ['texte' => $this->mot()]));
        self::assertFalse($this->regles->estTerminee($this->etat));

        // When la derniere revelation se termine
        $this->instantMs += 6_000;
        $this->jouer(Action::systeme('t2', 'temps_ecoule'));

        // Then c'est fini : classement par points (A : 42 + 68 ; B : 84 + 34), plus d'echeance
        self::assertTrue($this->regles->estTerminee($this->etat));
        self::assertNull($this->regles->echeance($this->etat));
        self::assertSame('fin', $this->etat['phase']);
        $classement = $this->regles->classement($this->etat);
        self::assertSame(['B', 'A'], array_column($classement, 'joueur'));
        self::assertSame([['joueur' => 'B', 'points' => 118], ['joueur' => 'A', 'points' => 110]], $classement);
        $fin = $this->evenements[count($this->evenements) - 1];
        self::assertSame(['partie.terminee', $classement], [$fin->type, $fin->donnees['classement']]);
        self::assertSame($classement, $this->vue('A')['classement']);
    }

    public function testAEgaliteLOrdreDArriveeDeparte(): void
    {
        $this->demarrerLeDessin(['A', 'B', 'C'], 1);
        $this->instantMs += 30_000;
        $this->jouer(Action::systeme('t', 'temps_ecoule'));

        self::assertSame(['A', 'B', 'C'], array_column($this->regles->classement($this->etat), 'joueur'));
    }

    public function testToutDessinEstRelayeDansLOrdreEtBorne(): void
    {
        $this->demarrerLeDessin(['A', 'B'], 1);
        $trait = ['op' => 'trait', 'id' => 1, 'couleur' => 4, 'epaisseur' => 1, 'points' => [[5, 5], [6, 6]], 'fin' => false];

        $this->jouer(new Action('d1', 'dessiner', 'A', $trait));
        $this->jouer(new Action('d2', 'dessiner', 'A', ['op' => 'remplir', 'x' => 3, 'y' => 4, 'couleur' => 2]));

        // Public (tous voient le dessin en direct), numerote, et garde dans l'etat pour qui arrive en cours de route
        self::assertSame(['dessin.action', null, ['index' => 1, 'action' => ['op' => 'remplir', 'x' => 3, 'y' => 4, 'couleur' => 2]]], [$this->evenements[0]->type, $this->evenements[0]->destinataire, $this->evenements[0]->donnees]);
        self::assertSame([$trait, ['op' => 'remplir', 'x' => 3, 'y' => 4, 'couleur' => 2]], $this->vue('B')['dessin']);
        self::assertSame([$trait, ['op' => 'remplir', 'x' => 3, 'y' => 4, 'couleur' => 2]], $this->vue('C_spectateur')['dessin']);
    }

    public function testSeulLeDessinateurDessineEtSeulementPendantLePhaseDeDessin(): void
    {
        $this->commencer(['A', 'B']);
        $this->refuse(new Action('d0', 'dessiner', 'A', ['op' => 'annuler']));

        $this->demarrerLeDessin(['A', 'B'], 2);
        $this->refuse(new Action('d1', 'dessiner', 'B', ['op' => 'annuler']));
        $this->refuse(new Action('d2', 'dessiner', 'A', ['op' => 'remplir', 'x' => 320, 'y' => 0, 'couleur' => 1]));
        $this->refuse(new Action('d3', 'dessiner', 'A', []));
    }

    public function testUnTraitNeDepassePas500PointsNiNeReprendApresSaFin(): void
    {
        $this->demarrerLeDessin(['A', 'B'], 1);
        $morceau = static fn (int $id, int $n, bool $fin): array => ['op' => 'trait', 'id' => $id, 'couleur' => 1, 'epaisseur' => 0, 'points' => array_fill(0, $n, [1, 1]), 'fin' => $fin];

        $this->jouer(new Action('d1', 'dessiner', 'A', $morceau(1, 300, false)));
        $this->refuse(new Action('d2', 'dessiner', 'A', $morceau(1, 201, false)));
        $this->jouer(new Action('d3', 'dessiner', 'A', $morceau(1, 200, true)));
        $this->refuse(new Action('d4', 'dessiner', 'A', $morceau(1, 1, false)));
        $this->jouer(new Action('d5', 'dessiner', 'A', $morceau(2, 1, true)));
    }

    public function testLaMancheEstBorneeA400ActionsEt4000Points(): void
    {
        // Given 400 actions deja jouees
        $this->demarrerLeDessin(['A', 'B'], 1);
        for ($i = 0; $i < 400; ++$i) {
            $this->jouer(new Action('d'.$i, 'dessiner', 'A', ['op' => 'annuler']));
        }

        // Then la 401e est refusee
        $this->refuse(new Action('trop', 'dessiner', 'A', ['op' => 'annuler']));

        // Et 4 000 points au plus : huit traits de 500, pas un point de plus
        $this->demarrerLeDessin(['A', 'B'], 3);
        for ($i = 0; $i < 8; ++$i) {
            $this->jouer(new Action('p'.$i, 'dessiner', 'A', ['op' => 'trait', 'id' => $i, 'couleur' => 1, 'epaisseur' => 0, 'points' => array_fill(0, 500, [1, 1]), 'fin' => true]));
        }
        $this->refuse(new Action('p9', 'dessiner', 'A', ['op' => 'trait', 'id' => 9, 'couleur' => 1, 'epaisseur' => 0, 'points' => [[1, 1]], 'fin' => true]));
    }

    public function testToutLeMondeAYTrouveDoncLaMancheFinitSansAttendre(): void
    {
        $this->demarrerLeDessin(['A', 'B', 'C'], 1);
        $mot = $this->mot();

        $this->jouer(new Action('g1', 'deviner', 'B', ['texte' => $mot]));
        self::assertSame('dessin', $this->etat['phase']);
        $this->jouer(new Action('g2', 'deviner', 'C', ['texte' => $mot]));

        self::assertSame('revelation', $this->etat['phase']);
    }

    public function testLeDessinateurQuiPartPendantLeDessinReveleEtGardeLesPointsDejaGagnes(): void
    {
        $this->demarrerLeDessin(['A', 'B', 'C'], 1);
        $this->jouer(new Action('g1', 'deviner', 'B', ['texte' => $this->mot()]));

        $this->jouer(Action::systeme('p1', 'joueur_parti', ['joueur' => 'A']));

        self::assertSame('revelation', $this->etat['phase']);
        self::assertSame(['B', 'C'], $this->etat['joueurs']);
        self::assertSame(['joueur.parti', 'manche.revelation'], array_map(static fn (EvenementDeJeu $e): string => $e->type, $this->evenements));
        self::assertSame(['B' => 100, 'A' => 50], $this->etat['pointsDeLaManche']);
        // Puis la manche suivante est celle de B (A n'est plus la)
        $this->instantMs += 6_000;
        $this->jouer(Action::systeme('t', 'temps_ecoule'));
        self::assertSame('B', $this->etat['dessinateur']);
    }

    public function testLeDessinateurQuiPartPendantLeChoixPasseALaMancheSuivante(): void
    {
        $this->commencer(['A', 'B', 'C']);

        $this->jouer(Action::systeme('p1', 'joueur_parti', ['joueur' => 'A']));

        self::assertSame(['choix', 'B'], [$this->etat['phase'], $this->etat['dessinateur']]);
        self::assertSame(['joueur.parti', 'manche.commence', 'mots.proposes'], array_map(static fn (EvenementDeJeu $e): string => $e->type, $this->evenements));
    }

    public function testQuandLeDernierDevineurNonTrouveurPartLaMancheSeTermine(): void
    {
        $this->demarrerLeDessin(['A', 'B', 'C'], 1);
        $this->jouer(new Action('g1', 'deviner', 'B', ['texte' => $this->mot()]));

        $this->jouer(Action::systeme('p1', 'joueur_parti', ['joueur' => 'C']));

        self::assertSame('revelation', $this->etat['phase']);
    }

    public function testUnDevineurQuiPartSansRienChangerAuTourLaisseLeDessinEnCours(): void
    {
        $this->demarrerLeDessin(['A', 'B', 'C', 'D'], 1);

        $this->jouer(Action::systeme('p1', 'joueur_parti', ['joueur' => 'D']));

        self::assertSame(['dessin', ['A', 'B', 'C']], [$this->etat['phase'], $this->etat['joueurs']]);
        self::assertSame(['A', 'B', 'C'], array_column((array) $this->vue('A')['joueurs'], 'id'));
        // D ne devine plus
        $this->refuseAvecCode('PAS_DEVINEUR', new Action('g', 'deviner', 'D', ['texte' => 'x']));
    }

    public function testUnJoueurPartiEstSauteDansLOrdreDesManches(): void
    {
        $this->demarrerLeDessin(['A', 'B', 'C'], 1);
        $this->jouer(Action::systeme('p1', 'joueur_parti', ['joueur' => 'B']));
        $this->instantMs += 30_000;
        $this->jouer(Action::systeme('t1', 'temps_ecoule'));

        $this->instantMs += 6_000;
        $this->jouer(Action::systeme('t2', 'temps_ecoule'));

        // B n'est plus la : C dessine, la manche est la 3e de 3 (le numero suit l'ordre d'arrivee)
        self::assertSame(['choix', 'C'], [$this->etat['phase'], $this->etat['dessinateur']]);
        self::assertSame([3, 3], [$this->vue('A')['manche'], $this->vue('A')['manches']]);
    }

    public function testSousLesDeuxJoueursLaPartieSArreteSurLeClassementDuMoment(): void
    {
        $this->demarrerLeDessin(['A', 'B'], 1);

        $this->jouer(Action::systeme('p1', 'joueur_parti', ['joueur' => 'B']));

        self::assertTrue($this->regles->estTerminee($this->etat));
        self::assertSame(['joueur.parti', 'partie.terminee'], array_map(static fn (EvenementDeJeu $e): string => $e->type, $this->evenements));
        self::assertSame([['joueur' => 'A', 'points' => 0]], $this->regles->classement($this->etat));
    }

    public function testSeulLeServeurFaitPartirUnJoueurPresent(): void
    {
        $this->commencer(['A', 'B', 'C']);

        $this->refuse(new Action('p1', 'joueur_parti', 'B', ['joueur' => 'C']));
        $this->refuse(Action::systeme('p2', 'joueur_parti', ['joueur' => 'INCONNU']));
        $this->refuse(Action::systeme('p3', 'joueur_parti', []));
    }

    public function testLaVueDeChacun(): void
    {
        // Given un dessin en cours ; B s'est trompe
        $this->demarrerLeDessin(['A', 'B', 'C'], 1);
        $mot = $this->mot();
        $this->jouer(new Action('g1', 'deviner', 'B', ['texte' => 'faux']));

        // Then le dessinateur voit le mot, pas de proposition, pas d'indice ; les autres l'indice seulement
        $dessinateur = $this->vue('A');
        self::assertSame(['dessinateur', 'dessin', $mot, null], [$dessinateur['role'], $dessinateur['phase'], $dessinateur['mot'], $dessinateur['propositions']]);
        foreach (['B', 'C', 'SPECTATEUR'] as $autre) {
            $vue = $this->vue($autre);
            self::assertNull($vue['mot'], $autre);
            self::assertNull($vue['propositions'], $autre);
            self::assertSame(str_repeat('_', mb_strlen($mot)), $vue['indice'], $autre);
            self::assertStringNotContainsString($mot, json_encode($vue, JSON_THROW_ON_ERROR), $autre);
        }
        self::assertSame(['devineur', 'devineur', 'spectateur'], [$this->vue('B')['role'], $this->vue('C')['role'], $this->vue('SPECTATEUR')['role']]);
        self::assertSame([1, 3, 'A'], [$this->vue('B')['manche'], $this->vue('B')['manches'], $this->vue('B')['dessinateur']]);

        // Et pendant le choix, seul le dessinateur voit les trois mots
        $this->commencer(['A', 'B', 'C']);
        self::assertCount(3, (array) $this->vue('A')['propositions']);
        self::assertNull($this->vue('B')['propositions']);
        self::assertNull($this->vue('A')['mot']);
        self::assertNull($this->vue('B')['indice']);
        self::assertStringNotContainsString($this->propositions()[0], json_encode($this->vue('B'), JSON_THROW_ON_ERROR));
    }

    public function testALaRevelationToutLeMondeVoitLeMotEtLesPoints(): void
    {
        $this->demarrerLeDessin(['A', 'B'], 1);
        $mot = $this->mot();
        $this->jouer(new Action('g1', 'deviner', 'B', ['texte' => $mot]));

        foreach (['A', 'B', 'SPECTATEUR'] as $qui) {
            $vue = $this->vue($qui);
            self::assertSame(['revelation', $mot, ['B' => 100, 'A' => 50]], [$vue['phase'], $vue['mot'], $vue['points']], $qui);
            self::assertNull($vue['indice'], $qui);
        }
    }

    /** @param list<string> $joueurs */
    private function commencer(array $joueurs): void
    {
        $this->etape = 0;
        $this->appliquer($this->regles->etatInitial($joueurs, new AleaDeGraine(7, 0), $this->maintenant()));
    }

    /**
     * Commence une partie, puis le premier dessinateur choisit son premier mot ; `$manche` ne sert qu'a numeroter les actions.
     *
     * @param list<string> $joueurs
     */
    private function demarrerLeDessin(array $joueurs, int $manche): void
    {
        $this->commencer($joueurs);
        $dessinateur = $this->etat['dessinateur'];
        self::assertIsString($dessinateur);
        $this->jouer(new Action('choix-'.$manche, 'choisir_mot', $dessinateur, ['mot' => $this->propositions()[0]]));
    }

    private function mot(): string
    {
        $mot = $this->etat['mot'];
        self::assertIsString($mot);

        return $mot;
    }

    private function jouer(Action $action): void
    {
        $this->appliquer($this->regles->appliquer($this->etat, $action, new AleaDeGraine(7, ++$this->etape), $this->maintenant()));
    }

    private function appliquer(Transition $transition): void
    {
        $this->etat = $transition->etat;
        $this->evenements = $transition->evenements;
    }

    private function refuse(Action $action): void
    {
        $this->refuseAvecCode('ACTION_ILLEGALE', $action);
    }

    private function refuseAvecCode(string $code, Action $action): void
    {
        $avant = $this->etat;
        try {
            $this->regles->appliquer($this->etat, $action, new AleaDeGraine(7, 99), $this->maintenant());
            self::fail($code.' attendu pour « '.$action->type.' ».');
        } catch (PartieException $refus) {
            self::assertSame($code, $refus->codeErreur());
        }
        self::assertSame($avant, $this->etat);
    }

    private function maintenant(): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('@'.intdiv($this->instantMs, 1000)))->modify(sprintf('+%d milliseconds', $this->instantMs % 1000));
    }

    /** @return list<string> */
    private function propositions(): array
    {
        $propositions = $this->etat['propositions'];
        self::assertIsArray($propositions);

        return array_values(array_filter($propositions, 'is_string'));
    }

    /** @return array<string, mixed> */
    private function vue(string $joueur): array
    {
        return $this->regles->vuePour($this->etat, $joueur);
    }
}
