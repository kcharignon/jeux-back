<?php

declare(strict_types=1);

namespace App\Tests\Jeu\OutputAdapter;

use App\Jeu\Domain\Model\Action;
use App\Jeu\Domain\Model\Partie;
use App\Jeu\Domain\Model\PartieId;
use App\Jeu\Infrastructure\Loader\PartiePostgreSQLLoader;
use App\Jeu\Infrastructure\Repository\PartiePostgreSQLRepository;
use App\Tests\Helper\Base\DatabaseTestCase;
use App\Tests\Helper\Jeu\MiniJeuDeComptage;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;

/** Persistance reelle : chaque test tourne dans une transaction annulee et cree ses propres donnees. */
final class PartiePostgreSQLLoaderTest extends DatabaseTestCase
{
    private const MIDI = '2026-12-20T12:00:00+00:00';

    private function partie(int $numero, string $creeLe = self::MIDI): Partie
    {
        $partie = Partie::creer(PartieId::depuis(ControlledUuidGenerator::identifiant($numero)), new MiniJeuDeComptage(), ['JOUEUR01', 'JOUEUR02'], $numero, new \DateTimeImmutable($creeLe));
        (new PartiePostgreSQLRepository($this->connexion()))->enregistrer($partie);

        return $partie;
    }

    private function loader(): PartiePostgreSQLLoader
    {
        return new PartiePostgreSQLLoader($this->connexion());
    }

    public function testLirePartieRendSonEtatSonNumeroEtSaFin(): void
    {
        $partie = $this->partie(1);

        $lue = $this->loader()->lire(ControlledUuidGenerator::identifiant(1));

        self::assertNotNull($lue);
        self::assertSame([ControlledUuidGenerator::identifiant(1), 'comptage', 0, false], [$lue->id, $lue->jeu, $lue->seq, $lue->terminee]);
        self::assertEquals($partie->etat(), $lue->etat);
    }

    public function testUnePartieInconnueOuUnIdentifiantMalFormeNEstPasTrouve(): void
    {
        self::assertNull($this->loader()->lire(ControlledUuidGenerator::identifiant(404)));
        self::assertNull($this->loader()->lire('pas-un-uuid'));
        self::assertNull($this->loader()->lire("x'; DROP TABLE partie; --"));
    }

    public function testLesEvenementsVisiblesSontLesPublicsEtLesSiensDansLaFenetreDemandee(): void
    {
        // Given une partie avec deux secrets prives (un par joueur), puis un coup public au numero 1
        $partie = $this->partie(1);
        $regles = new MiniJeuDeComptage();
        $partie->appliquer($regles, new Action('a1', 'ajouter', 'JOUEUR01', ['valeur' => 2]), new \DateTimeImmutable(self::MIDI));
        (new PartiePostgreSQLRepository($this->connexion()))->enregistrer($partie);
        $id = ControlledUuidGenerator::identifiant(1);

        // When JOUEUR01 lit tout (de 0 a 1 inclus, apres -1)
        $siens = $this->loader()->evenementsVisibles($id, 'JOUEUR01', -1, 1);

        // Then il voit le debut public, SON secret (pas celui de l'autre) puis le coup, dans l'ordre
        $types = array_map(static fn ($e): string => $e->type, $siens);
        self::assertSame(1, count(array_filter($types, static fn (string $t): bool => 'secret.recu' === $t)));
        self::assertContains('partie.commencee', $types);
        self::assertSame('compte.ajoute', end($types));
        $dernier = end($siens);
        self::assertNotFalse($dernier);
        self::assertSame(1, $dernier->seq);

        // Et un autre joueur n'a pas le secret du premier ; un membre inconnu n'a que le public
        $autre = $this->loader()->evenementsVisibles($id, 'JOUEUR02', -1, 1);
        $secretsDeLAutre = array_values(array_filter($autre, static fn ($e): bool => 'secret.recu' === $e->type));
        self::assertCount(1, $secretsDeLAutre);
        self::assertNotEquals(array_values(array_filter($siens, static fn ($e): bool => 'secret.recu' === $e->type))[0]->donnees, $secretsDeLAutre[0]->donnees);
        $inconnu = $this->loader()->evenementsVisibles($id, 'JOUEUR99', -1, 1);
        self::assertSame([], array_values(array_filter($inconnu, static fn ($e): bool => 'secret.recu' === $e->type)));

        // Et la fenetre est respectee : rien apres 1, rien avant 1 quand on part de 1
        self::assertSame([], $this->loader()->evenementsVisibles($id, 'JOUEUR01', 1, 1));
        self::assertSame(['compte.ajoute'], array_map(static fn ($e): string => $e->type, $this->loader()->evenementsVisibles($id, 'JOUEUR01', 0, 5)));
    }

    public function testLesPartiesEchuesSontCellesDontLEcheanceEstPasseeEtNonTerminees(): void
    {
        // Given une partie dont l'echeance est midi + 30 s, une autre creee deux minutes plus tard
        $this->partie(1);
        $this->partie(2, '2026-12-20T12:02:00+00:00');

        // Then a midi pile rien n'est echu ; a 12:00:30 pile la premiere (echeance incluse) ; plus tard les deux, par ordre d'echeance
        self::assertSame([], $this->loader()->echues(new \DateTimeImmutable(self::MIDI), 10));
        $echues = $this->loader()->echues(new \DateTimeImmutable('2026-12-20T12:00:30+00:00'), 10);
        self::assertSame([ControlledUuidGenerator::identifiant(1)], array_map(static fn ($p): string => $p->partieId, $echues));
        self::assertSame(0, $echues[0]->seq);
        $toutes = $this->loader()->echues(new \DateTimeImmutable('2026-12-20T13:00:00+00:00'), 10);
        self::assertSame([ControlledUuidGenerator::identifiant(1), ControlledUuidGenerator::identifiant(2)], array_map(static fn ($p): string => $p->partieId, $toutes));

        // Et la limite est respectee
        self::assertCount(1, $this->loader()->echues(new \DateTimeImmutable('2026-12-20T13:00:00+00:00'), 1));
    }

    public function testUnePartieTermineeNEstJamaisEchue(): void
    {
        // Given une partie finie (le total atteint la cible : plus d'echeance)
        $partie = $this->partie(1);
        $regles = new MiniJeuDeComptage();
        foreach ([1, 2, 3, 4, 5, 6] as $i) {
            if ($partie->estTerminee()) {
                break;
            }
            $joueur = 1 === $i % 2 ? 'JOUEUR01' : 'JOUEUR02';
            $partie->appliquer($regles, new Action('a'.$i, 'ajouter', $joueur, ['valeur' => 3]), new \DateTimeImmutable(self::MIDI));
        }
        (new PartiePostgreSQLRepository($this->connexion()))->enregistrer($partie);

        self::assertTrue($partie->estTerminee());
        self::assertSame([], $this->loader()->echues(new \DateTimeImmutable('2030-01-01T00:00:00+00:00'), 10));
        self::assertTrue($this->loader()->lire(ControlledUuidGenerator::identifiant(1))?->terminee);
    }
}
