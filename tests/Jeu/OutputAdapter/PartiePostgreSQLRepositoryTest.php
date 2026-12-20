<?php

declare(strict_types=1);

namespace App\Tests\Jeu\OutputAdapter;

use App\Jeu\Domain\Model\Action;
use App\Jeu\Domain\Model\Partie;
use App\Jeu\Domain\Model\PartieId;
use App\Jeu\Infrastructure\Repository\PartiePostgreSQLRepository;
use App\Tests\Helper\Base\DatabaseTestCase;
use App\Tests\Helper\Jeu\MiniJeuDeComptage;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/** Persistance reelle : chaque test tourne dans une transaction annulee et cree ses propres donnees. */
final class PartiePostgreSQLRepositoryTest extends DatabaseTestCase
{
    private const MIDI = '2026-12-20T12:00:00+00:00';

    public function testUnePartieEnregistreeEtRetrouveeEstIdentiqueAvecSonJournal(): void
    {
        // Given une partie a deux, deux coups joues, enregistree
        $regles = new MiniJeuDeComptage();
        $id = PartieId::depuis(ControlledUuidGenerator::identifiant(1));
        $partie = Partie::creer($id, $regles, ['JOUEUR01', 'JOUEUR02'], 4242, new \DateTimeImmutable(self::MIDI));
        $partie->appliquer($regles, new Action('a1', 'ajouter', 'JOUEUR01', ['valeur' => 2]), new \DateTimeImmutable(self::MIDI));
        $partie->appliquer($regles, new Action('a2', 'ajouter', 'JOUEUR02', ['valeur' => 3]), new \DateTimeImmutable(self::MIDI));
        $attendu = $partie->etat();
        $this->repository()->enregistrer($partie);

        // When on la retrouve
        $retrouvee = $this->repository()->trouver($id);

        // Then etat, graine, joueurs, numero, echeance et cles d'idempotence sont ceux d'avant
        self::assertNotNull($retrouvee);
        self::assertEquals($attendu, $retrouvee->etat());
        self::assertSame(4242, $retrouvee->graine());
        self::assertSame(['JOUEUR01', 'JOUEUR02'], $retrouvee->joueurs());
        self::assertSame(2, $retrouvee->seq());
        self::assertFalse($retrouvee->estTerminee());
        self::assertSame('2026-12-20T12:00:30+00:00', $retrouvee->echeance()?->format(\DATE_ATOM));
        self::assertSame(self::MIDI, $retrouvee->creeLe()->format(\DATE_ATOM));

        // Et le journal : deux actions numerotees 1 et 2, les evenements du debut sous le numero 0
        self::assertEquals([1, 2], $this->connexion()->fetchFirstColumn('SELECT seq FROM action_partie WHERE partie_id = :id ORDER BY seq', ['id' => $id->valeur()]));
        self::assertEquals([0, 0, 0, 1, 2], ($this->connexion()->fetchFirstColumn('SELECT seq FROM evenement_partie WHERE partie_id = :id ORDER BY seq, rang', ['id' => $id->valeur()])));

        // Et la reprise rejoue l'action deja au journal sans rien ajouter
        $retrouvee->appliquer($regles, new Action('a2', 'ajouter', 'JOUEUR02', ['valeur' => 3]), new \DateTimeImmutable(self::MIDI));
        self::assertSame([], $retrouvee->tirerActions());
    }

    public function testLesEvenementsPrivesGardentLeurDestinataire(): void
    {
        // Given une partie enregistree : chaque joueur a recu son secret en prive
        $id = PartieId::depuis(ControlledUuidGenerator::identifiant(2));
        $this->repository()->enregistrer(Partie::creer($id, new MiniJeuDeComptage(), ['JOUEUR01', 'JOUEUR02'], 1, new \DateTimeImmutable(self::MIDI)));

        // Then les evenements `secret.recu` ont chacun leur destinataire, et `partie.commencee` est public
        self::assertSame(
            [['secret.recu', 'JOUEUR01'], ['secret.recu', 'JOUEUR02'], ['partie.commencee', null]],
            array_map(static fn (array $ligne): array => [$ligne['type'], $ligne['destinataire']], $this->connexion()->fetchAllAssociative('SELECT type, destinataire FROM evenement_partie WHERE partie_id = :id ORDER BY rang', ['id' => $id->valeur()])),
        );
    }

    public function testUnePartieTermineeEstGardeeTermineeSansEcheance(): void
    {
        // Given une partie gagnee en quatre coups
        $regles = new MiniJeuDeComptage();
        $id = PartieId::depuis(ControlledUuidGenerator::identifiant(3));
        $partie = Partie::creer($id, $regles, ['JOUEUR01', 'JOUEUR02'], 9, new \DateTimeImmutable(self::MIDI));
        foreach ([['JOUEUR01', 3], ['JOUEUR02', 3], ['JOUEUR01', 2], ['JOUEUR02', 2]] as $i => [$joueur, $valeur]) {
            $partie->appliquer($regles, new Action('a'.$i, 'ajouter', $joueur, ['valeur' => $valeur]), new \DateTimeImmutable(self::MIDI));
        }
        $this->repository()->enregistrer($partie);

        // When on la retrouve
        $retrouvee = $this->repository()->trouver($id);

        // Then elle est terminee et n'attend plus le temps
        self::assertNotNull($retrouvee);
        self::assertTrue($retrouvee->estTerminee());
        self::assertNull($retrouvee->echeance());
    }

    public function testUnePartieInconnueNEstPasTrouvee(): void
    {
        self::assertNull($this->repository()->trouver(PartieId::depuis(ControlledUuidGenerator::identifiant(404))));
    }

    public function testUneCleDIdempotenceNeSEcritQuUneFois(): void
    {
        // Given une partie dont l'action `a1` est deja au journal
        $regles = new MiniJeuDeComptage();
        $id = PartieId::depuis(ControlledUuidGenerator::identifiant(4));
        $partie = Partie::creer($id, $regles, ['JOUEUR01', 'JOUEUR02'], 3, new \DateTimeImmutable(self::MIDI));
        $partie->appliquer($regles, new Action('a1', 'ajouter', 'JOUEUR01', ['valeur' => 1]), new \DateTimeImmutable(self::MIDI));
        $this->repository()->enregistrer($partie);

        // When une copie qui ignore ce journal rejoue la meme cle sous un autre numero
        $copie = Partie::charger([
            'id' => $id->valeur(), 'jeu' => 'comptage', 'graine' => 3, 'joueurs' => ['JOUEUR01', 'JOUEUR02'],
            'creeLe' => new \DateTimeImmutable(self::MIDI), 'etat' => $partie->etat(), 'seq' => 1, 'terminee' => false,
            'echeance' => $partie->echeance(), 'idsAppliques' => [],
        ]);
        $copie->appliquer($regles, new Action('a1', 'ajouter', 'JOUEUR02', ['valeur' => 1]), new \DateTimeImmutable(self::MIDI));

        // Then la base refuse le doublon
        $this->expectException(UniqueConstraintViolationException::class);
        $this->repository()->enregistrer($copie);
    }

    public function testUneEcritureSansVerrouQuiDepasseUneAutreLeve(): void
    {
        // Given une partie enregistree, dont une copie perimee (numero 0) joue un coup
        $regles = new MiniJeuDeComptage();
        $id = PartieId::depuis(ControlledUuidGenerator::identifiant(5));
        $partie = Partie::creer($id, $regles, ['JOUEUR01', 'JOUEUR02'], 3, new \DateTimeImmutable(self::MIDI));
        $this->repository()->enregistrer($partie);
        $partie->appliquer($regles, new Action('a1', 'ajouter', 'JOUEUR01', ['valeur' => 1]), new \DateTimeImmutable(self::MIDI));
        $this->repository()->enregistrer($partie);
        $perimee = Partie::charger([
            'id' => $id->valeur(), 'jeu' => 'comptage', 'graine' => 3, 'joueurs' => ['JOUEUR01', 'JOUEUR02'],
            'creeLe' => new \DateTimeImmutable(self::MIDI), 'etat' => Partie::creer($id, $regles, ['JOUEUR01', 'JOUEUR02'], 3, new \DateTimeImmutable(self::MIDI))->etat(),
            'seq' => 0, 'terminee' => false, 'echeance' => null, 'idsAppliques' => [],
        ]);
        $perimee->appliquer($regles, new Action('b1', 'ajouter', 'JOUEUR01', ['valeur' => 2]), new \DateTimeImmutable(self::MIDI));

        // When elle tente d'ecrire
        // Then elle est refusee plutot que d'ecraser le coup deja joue
        $this->expectException(\LogicException::class);
        $this->repository()->enregistrer($perimee);
    }

    private function repository(): PartiePostgreSQLRepository
    {
        return new PartiePostgreSQLRepository($this->connexion());
    }
}
