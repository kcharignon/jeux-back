<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Domain;

use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Domain\Interface\ReglesDuJeu;
use App\Jeu\Domain\Model\Action;
use App\Jeu\Domain\Model\Partie;
use App\Jeu\Domain\Model\PartieId;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

/**
 * Le contrat commun a TOUS les jeux (ADR 0004) : un jeu l'herite et fournit ses regles, un scenario et ses secrets.
 *  - une partie se rejoue a l'identique depuis sa graine et son journal ;
 *  - aucune vue, aucun evenement public ni prive ne livre le secret d'un autre joueur ;
 *  - une action rejouee (meme `id`) n'a pas d'effet de plus ; une action refusee ne change rien ;
 *  - les bornes de joueurs sont tenues ; une partie terminee refuse toute action.
 */
abstract class ContratDeReglesTestCase extends TestCase
{
    protected const GRAINE = 20261220;

    abstract protected function regles(): ReglesDuJeu;

    /** @return list<string> exactement `joueursMin()` identifiants publics distincts, ou davantage jusqu'a `joueursMax()` */
    abstract protected function joueurs(int $nombre): array;

    /**
     * La prochaine action LEGALE de ce scenario pour cet etat ; null quand le scenario s'arrete (la partie est finie).
     *
     * @param array<string, mixed> $etat
     */
    abstract protected function prochaineAction(array $etat, int $numero, \DateTimeImmutable $maintenant): ?Action;

    /**
     * Les mots que SEUL un joueur a le droit de voir (sa main, son mot a dessiner), par joueur.
     *
     * @param array<string, mixed> $etat
     *
     * @return array<string, list<string>>
     */
    abstract protected function secretsParJoueur(array $etat): array;

    /**
     * Une action que les regles refusent dans cet etat (mauvais joueur, hors bornes).
     *
     * @param array<string, mixed> $etat
     */
    abstract protected function actionIllegale(array $etat): Action;

    final public function testUnePartieSeRejoueALIdentiqueDepuisSaGraineEtSonJournal(): void
    {
        // Given une partie jouee jusqu'au bout
        $regles = $this->regles();
        $joueurs = $this->joueurs($regles->joueursMin());
        [$partie, $journal] = $this->jouer($regles, $joueurs, self::GRAINE);

        // When on la recree avec la meme graine et qu'on rejoue le journal
        $copie = Partie::creer(PartieId::depuis(ControlledUuidGenerator::identifiant(50)), $regles, $joueurs, self::GRAINE, $this->debut());
        foreach ($journal as [$action, $instant]) {
            $copie->appliquer($regles, $action, $instant);
        }

        // Then l'etat, le numero de sequence, le classement et les evenements sont identiques
        self::assertSame($partie->seq(), $copie->seq());
        self::assertEquals($partie->etat(), $copie->etat());
        self::assertSame($partie->classement($regles), $copie->classement($regles));
        self::assertEquals($partie->tirerEvenements(), $copie->tirerEvenements());
    }

    final public function testDeuxGrainesDifferentesDonnentDesPartiesDifferentes(): void
    {
        // Given deux parties de graines differentes
        $regles = $this->regles();
        $joueurs = $this->joueurs($regles->joueursMin());
        $a = Partie::creer(PartieId::depuis(ControlledUuidGenerator::identifiant(51)), $regles, $joueurs, 1, $this->debut());
        $b = Partie::creer(PartieId::depuis(ControlledUuidGenerator::identifiant(52)), $regles, $joueurs, 2, $this->debut());

        // Then l'alea a joue : les secrets ne sont pas les memes
        self::assertNotEquals($this->secretsParJoueur($a->etat()), $this->secretsParJoueur($b->etat()));
    }

    final public function testAucuneVueNiAucunEvenementNeLivreLeSecretDUnAutre(): void
    {
        // Given une partie jouee pas a pas, observee a chaque etape
        $regles = $this->regles();
        $joueurs = $this->joueurs($regles->joueursMin());
        $partie = Partie::creer(PartieId::depuis(ControlledUuidGenerator::identifiant(53)), $regles, $joueurs, self::GRAINE, $this->debut());
        $vuUnSecret = false;
        $verifier = function (Partie $partie) use ($regles, $joueurs, &$vuUnSecret): void {
            // Un jeu n'a pas de secret a chaque instant (le mot est public a la revelation) : on exige seulement d'en croiser un.
            $secrets = $this->secretsParJoueur($partie->etat());
            $vuUnSecret = $vuUnSecret || [] !== $secrets;
            foreach ([...$joueurs, 'SPECTATEUR'] as $spectateur) {
                $vue = json_encode($partie->vuePour($regles, $spectateur), \JSON_THROW_ON_ERROR);
                foreach ($secrets as $proprietaire => $mots) {
                    foreach ($mots as $mot) {
                        if ($proprietaire !== $spectateur) {
                            self::assertStringNotContainsString($mot, $vue, sprintf('La vue de %s livre un secret de %s.', $spectateur, $proprietaire));
                        }
                    }
                }
            }
            foreach ($partie->tirerEvenements() as ['evenement' => $evenement]) {
                $contenu = json_encode($evenement->donnees, \JSON_THROW_ON_ERROR);
                foreach ($secrets as $proprietaire => $mots) {
                    foreach ($mots as $mot) {
                        if ($evenement->estPublic() || $evenement->destinataire !== $proprietaire) {
                            self::assertStringNotContainsString($mot, $contenu, sprintf('Un evenement `%s` livre un secret de %s a qui n\'y a pas droit.', $evenement->type, $proprietaire));
                        }
                    }
                }
            }
        };

        // When on joue chaque action du scenario
        $verifier($partie);
        $instant = $this->debut();
        for ($numero = 1; $numero <= 200 && !$partie->estTerminee(); ++$numero) {
            $action = $this->prochaineAction($partie->etat(), $numero, $instant);
            if (null === $action) {
                break;
            }
            $instant = $this->instantApres($action, $instant);
            $partie->appliquer($regles, $action, $instant);

            // Then rien de ce qui part vers un client ne contient le secret d'un autre
            $verifier($partie);
        }
        self::assertGreaterThan(0, $partie->seq(), 'Le scenario doit jouer au moins une action.');
        self::assertTrue($vuUnSecret, 'Le scenario doit croiser au moins un secret, sinon le test ne prouve rien.');
    }

    final public function testUneActionRejoueeSansEffetDePlus(): void
    {
        // Given une partie ou une action a ete acceptee
        $regles = $this->regles();
        $partie = Partie::creer(PartieId::depuis(ControlledUuidGenerator::identifiant(54)), $regles, $this->joueurs($regles->joueursMin()), self::GRAINE, $this->debut());
        $action = $this->prochaineAction($partie->etat(), 1, $this->debut());
        self::assertNotNull($action);
        $instant = $this->instantApres($action, $this->debut());
        $partie->appliquer($regles, $action, $instant);
        $partie->tirerActions();
        $partie->tirerEvenements();
        $etat = $partie->etat();

        // When la meme action (meme `id`) arrive de nouveau, par exemple apres une coupure
        $partie->appliquer($regles, $action, $instant);

        // Then rien ne change : ni l'etat, ni le numero, ni le journal, ni les evenements
        self::assertSame(1, $partie->seq());
        self::assertEquals($etat, $partie->etat());
        self::assertSame([], $partie->tirerActions());
        self::assertSame([], $partie->tirerEvenements());
    }

    final public function testUneActionRefuseeNeChangeRienEtNEntrePasAuJournal(): void
    {
        // Given une partie qui commence
        $regles = $this->regles();
        $partie = Partie::creer(PartieId::depuis(ControlledUuidGenerator::identifiant(55)), $regles, $this->joueurs($regles->joueursMin()), self::GRAINE, $this->debut());
        $partie->tirerEvenements();
        $etat = $partie->etat();

        // When une action illegale arrive
        try {
            $partie->appliquer($regles, $this->actionIllegale($etat), $this->debut());
            self::fail('Une action illegale doit etre refusee.');
        } catch (PartieException $refus) {
            // Then ACTION_ILLEGALE, et la partie est exactement comme avant
            self::assertSame('ACTION_ILLEGALE', $refus->codeErreur());
        }
        self::assertSame(0, $partie->seq());
        self::assertEquals($etat, $partie->etat());
        self::assertSame([], $partie->tirerActions());
        self::assertSame([], $partie->tirerEvenements());
    }

    final public function testLesBornesDeJoueursSontTenues(): void
    {
        $regles = $this->regles();
        $tropPeu = $regles->joueursMin() - 1;
        $trop = $regles->joueursMax() + 1;

        foreach ([$tropPeu, $trop] as $nombre) {
            try {
                Partie::creer(PartieId::depuis(ControlledUuidGenerator::identifiant(56)), $regles, $this->joueursSansBorne($nombre), self::GRAINE, $this->debut());
                self::fail(sprintf('%d joueurs doivent etre refuses.', $nombre));
            } catch (PartieException $refus) {
                self::assertSame('NOMBRE_DE_JOUEURS_INVALIDE', $refus->codeErreur());
            }
        }
        foreach ([$regles->joueursMin(), $regles->joueursMax()] as $nombre) {
            $partie = Partie::creer(PartieId::depuis(ControlledUuidGenerator::identifiant(57)), $regles, $this->joueurs($nombre), self::GRAINE, $this->debut());
            self::assertCount($nombre, $partie->joueurs());
        }
    }

    final public function testUnePartieTermineeRefuseToutesLesActions(): void
    {
        // Given une partie jouee jusqu'au bout
        $regles = $this->regles();
        [$partie] = $this->jouer($regles, $this->joueurs($regles->joueursMin()), self::GRAINE);
        self::assertTrue($partie->estTerminee());
        self::assertNull($partie->echeance(), 'Une partie terminee n\'attend plus le temps.');
        self::assertNotEmpty($partie->classement($regles));

        // When une action arrive apres la fin
        // Then PARTIE_TERMINEE
        try {
            $partie->appliquer($regles, new Action('apres-la-fin', 'ajouter', $partie->joueurs()[0], ['valeur' => 1]), $this->debut());
            self::fail('Une partie terminee refuse les actions.');
        } catch (PartieException $refus) {
            self::assertSame('PARTIE_TERMINEE', $refus->codeErreur());
        }
    }

    /**
     * @param list<string> $joueurs
     *
     * @return array{0: Partie, 1: list<array{0: Action, 1: \DateTimeImmutable}>}
     */
    private function jouer(ReglesDuJeu $regles, array $joueurs, int $graine): array
    {
        $partie = Partie::creer(PartieId::depuis(ControlledUuidGenerator::identifiant(49)), $regles, $joueurs, $graine, $this->debut());
        $journal = [];
        $instant = $this->debut();
        for ($numero = 1; $numero <= 200 && !$partie->estTerminee(); ++$numero) {
            $action = $this->prochaineAction($partie->etat(), $numero, $instant);
            if (null === $action) {
                break;
            }
            $instant = $this->instantApres($action, $instant);
            $partie->appliquer($regles, $action, $instant);
            $journal[] = [$action, $instant];
        }

        return [$partie, $journal];
    }

    /** Une action systeme arrive quand l'echeance est passee ; les autres, une seconde apres la precedente. */
    private function instantApres(Action $action, \DateTimeImmutable $instant): \DateTimeImmutable
    {
        return $action->estSysteme() ? $instant->modify('+1 hour') : $instant->modify('+1 second');
    }

    protected function debut(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-20T20:00:00+00:00');
    }

    /** @return list<string> */
    private function joueursSansBorne(int $nombre): array
    {
        return array_map(static fn (int $i): string => sprintf('JOUEUR%02d', $i), range(1, max(0, $nombre)));
    }
}
