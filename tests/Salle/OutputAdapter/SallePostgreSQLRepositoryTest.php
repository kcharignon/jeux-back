<?php

declare(strict_types=1);

namespace App\Tests\Salle\OutputAdapter;

use App\Salle\Domain\Model\CodeSalle;
use App\Salle\Domain\Model\JoueurId;
use App\Salle\Domain\Model\MembreId;
use App\Salle\Domain\Model\Pseudo;
use App\Salle\Domain\Model\Salle;
use App\Salle\Domain\Model\SalleId;
use App\Salle\Infrastructure\Repository\SallePostgreSQLRepository;
use App\Shared\Infrastructure\Persistance\Colonne;
use App\Tests\Helper\Base\DatabaseTestCase;
use App\Tests\Helper\Builder\SalleBuilder;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/** Persistance reelle : chaque test tourne dans une transaction annulee et cree ses propres donnees. */
final class SallePostgreSQLRepositoryTest extends DatabaseTestCase
{
    private const MIDI = '2026-12-20T12:00:00+00:00';

    public function testUneSalleEnregistreePuisRetrouveeEstIdentique(): void
    {
        // Given une salle de trois joueurs, dont un pseudo accentue
        $repository = $this->repository();
        $repository->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Léa')->avecMembre(2, 'Bruno')->avecMembre(3, 'Chloé')->build());

        // When on la retrouve par son code, en minuscules ou non (le domaine normalise)
        $salle = $repository->trouverParCode(CodeSalle::depuis('k7m2qx'), new \DateTimeImmutable('2026-12-20T13:00:00+00:00'));

        // Then c'est la meme : code, instants, capacite, membres dans l'ordre d'arrivee, hote
        self::assertNotNull($salle);
        self::assertSame('K7M2QX', $salle->code()->valeur());
        self::assertSame(ControlledUuidGenerator::identifiant(100), $salle->id()->valeur());
        self::assertSame('2026-12-20T20:00:00+00:00', $salle->expireLe()->format(\DATE_ATOM));
        self::assertSame(8, $salle->capacite());
        self::assertSame(['Léa', 'Bruno', 'Chloé'], array_map(static fn ($m): string => $m->pseudo()->valeur(), $salle->membres()));
        self::assertSame([true, false, false], array_map(static fn ($m): bool => $m->estHote(), $salle->membres()));
        self::assertSame('2026-12-20T12:02:00+00:00', $salle->membres()[2]->rejointLe()->format(\DATE_ATOM));
    }

    public function testUneSalleExpireeNEstPasTrouveeParSonCodeMaisSonMembreLaTrouveEncore(): void
    {
        // Given une salle qui expire a 20 h
        $repository = $this->repository();
        $repository->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());
        $code = CodeSalle::depuis('K7M2QX');

        // Then a 19 h 59 elle existe, a 20 h pile (exclusif) elle n'existe plus par son code...
        self::assertNotNull($repository->trouverParCode($code, new \DateTimeImmutable('2026-12-20T19:59:59+00:00')));
        self::assertNull($repository->trouverParCode($code, new \DateTimeImmutable('2026-12-20T20:00:00+00:00')));
        // ... mais son membre peut encore la retrouver pour la quitter (non purgee)
        self::assertNotNull($repository->trouverCourante($this->joueur(1)));
        self::assertNull($repository->trouverCourante($this->joueur(9)));
    }

    public function testEnregistrerRemplaceLesMembresEtGardeLOrdreEtLHote(): void
    {
        // Given une salle de trois
        $repository = $this->repository();
        $repository->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->avecMembre(3, 'Chloe')->build());
        $salle = $repository->trouverCourante($this->joueur(1));
        self::assertNotNull($salle);

        // When l'hote part et que la salle est reenregistree
        $salle->quitter($this->joueur(1));
        $repository->enregistrer($salle);

        // Then une seule ligne de salle, Bruno hote, Chloe apres lui, Lea n'est plus nulle part
        self::assertSame(1, $this->compter('salle'));
        $apres = $repository->trouverParCode(CodeSalle::depuis('K7M2QX'), new \DateTimeImmutable(self::MIDI));
        self::assertNotNull($apres);
        self::assertSame(['Bruno', 'Chloe'], array_map(static fn ($m): string => $m->pseudo()->valeur(), $apres->membres()));
        self::assertTrue($apres->membres()[0]->estHote());
        self::assertNull($repository->trouverCourante($this->joueur(1)));
    }

    public function testSupprimerEmporteLesMembres(): void
    {
        $repository = $this->repository();
        $salle = SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build();
        $repository->enregistrer($salle);

        $repository->supprimer($salle);

        self::assertSame(0, $this->compter('salle'));
        self::assertSame(0, $this->compter('membre_salle'));
    }

    public function testUnCodeEstIndisponibleTantQueSaLigneExisteMemeExpiree(): void
    {
        $repository = $this->repository();
        $repository->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->creeLe('2026-12-19T00:00:00+00:00')->build());

        self::assertFalse($repository->codeDisponible(CodeSalle::depuis('K7M2QX')));
        self::assertTrue($repository->codeDisponible(CodeSalle::depuis('ABCDEF')));
    }

    public function testLaBaseRefuseUnJoueurDansDeuxSalles(): void
    {
        // Given le joueur 1 dans une salle
        $repository = $this->repository();
        $repository->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());

        // Then l'enregistrer aussi dans une autre salle viole la cle du membre
        $this->expectException(UniqueConstraintViolationException::class);
        $repository->enregistrer(SalleBuilder::uneSalle()->avecId(101)->avecCode('AAAAAA')->avecMembre(1, 'Lea')->build());
    }

    public function testLaBaseRefuseDeuxPseudosEquivalentsDansUneSalle(): void
    {
        // Then « Lea » et « LÉA » (meme cle) ne tiennent pas dans la meme salle
        $this->expectException(UniqueConstraintViolationException::class);
        $this->repository()->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'LÉA')->build());
    }

    public function testLaBaseRefuseDeuxSallesDeMemeCode(): void
    {
        $repository = $this->repository();
        $repository->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());

        $this->expectException(UniqueConstraintViolationException::class);
        $repository->enregistrer(SalleBuilder::uneSalle()->avecId(101)->avecMembre(2, 'Bruno')->build());
    }

    public function testLaBaseRefuseDeuxHotes(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);
        $this->repository()->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());
        $this->connexion()->executeStatement(
            "INSERT INTO membre_salle (salle_id, joueur_id, id_public, pseudo, cle_pseudo, rejoint_le, est_hote) VALUES (:salle, :joueur, 'MEMBREZZ', 'Bruno', 'bruno', '2026-12-20 12:01:00', true)",
            ['salle' => ControlledUuidGenerator::identifiant(100), 'joueur' => ControlledUuidGenerator::identifiant(2)],
        );
    }

    public function testUnMembreRenommePuisReenregistreGardeSaPlaceEtLaCleDeSonNouveauPseudo(): void
    {
        // Given une salle de trois
        $repository = $this->repository();
        $repository->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->avecMembre(3, 'Chloe')->build());
        $salle = $repository->trouverCourante($this->joueur(2));
        self::assertNotNull($salle);

        // When Bruno devient « Éric » et que la salle est reenregistree
        $salle->renommer($this->joueur(2), Pseudo::depuis('Éric'));
        $repository->enregistrer($salle);

        // Then il est toujours au milieu, la cle de pseudo suit (« eric ») et libere l'ancienne : « Bruno » est de nouveau libre
        $apres = $repository->trouverParCode(CodeSalle::depuis('K7M2QX'), new \DateTimeImmutable(self::MIDI));
        self::assertNotNull($apres);
        self::assertSame(['Lea', 'Éric', 'Chloe'], array_map(static fn ($m): string => $m->pseudo()->valeur(), $apres->membres()));
        self::assertSame('eric', $this->connexion()->fetchOne('SELECT cle_pseudo FROM membre_salle WHERE joueur_id = :j', ['j' => ControlledUuidGenerator::identifiant(2)]));
        $apres->rejoindre($this->joueur(4), Pseudo::depuis('Bruno'), MembreId::depuis(SalleBuilder::idMembre(4)), new \DateTimeImmutable(self::MIDI));
        $repository->enregistrer($apres);
        self::assertSame(4, $this->compter('membre_salle'));
    }

    public function testLesIdentifiantsPublicsSontGardesEtUnRenommageNeLesChangePas(): void
    {
        // Given une salle de deux, enregistree
        $repository = $this->repository();
        $repository->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build());

        // When Bruno se renomme et la salle est reenregistree (les membres sont reecrits)
        $salle = $repository->trouverCourante($this->joueur(2));
        self::assertNotNull($salle);
        $salle->renommer($this->joueur(2), Pseudo::depuis('Éric'));
        $repository->enregistrer($salle);

        // Then les identifiants publics n'ont pas bouge
        $apres = $repository->trouverParCode(CodeSalle::depuis('K7M2QX'), new \DateTimeImmutable(self::MIDI));
        self::assertNotNull($apres);
        self::assertSame(['MEMBREAB', 'MEMBREAC'], array_map(static fn ($m): string => $m->id()->valeur(), $apres->membres()));
    }

    public function testLaBaseRefuseDeuxMembresAvecLeMemeIdentifiantPublicDansUneSalle(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);
        $repository = $this->repository();
        $repository->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());
        $this->connexion()->executeStatement(
            "INSERT INTO membre_salle (salle_id, joueur_id, id_public, pseudo, cle_pseudo, rejoint_le, est_hote) VALUES (:salle, :joueur, 'MEMBREAB', 'Bruno', 'bruno', '2026-12-20 12:01:00', false)",
            ['salle' => ControlledUuidGenerator::identifiant(100), 'joueur' => ControlledUuidGenerator::identifiant(2)],
        );
    }

    public function testUnChangementAnnuleNeLaisseAucunEvenementEtUnChangementValideEnLaisseUnParChangement(): void
    {
        // Given une salle creee par Lea (evenement 1 : son arrivee)
        $repository = $this->repository();
        $salle = Salle::creer(SalleId::depuis(ControlledUuidGenerator::identifiant(100)), CodeSalle::depuis('K7M2QX'), $this->joueur(1), MembreId::depuis('MEMBREAB'), Pseudo::depuis('Lea'), new \DateTimeImmutable(self::MIDI));
        $repository->enregistrer($salle);

        // When Bruno arrive puis se renomme, chacun enregistre
        $salle = $repository->trouverParCode(CodeSalle::depuis('K7M2QX'), new \DateTimeImmutable(self::MIDI));
        self::assertNotNull($salle);
        $salle->rejoindre($this->joueur(2), Pseudo::depuis('Bruno'), MembreId::depuis('MEMBREAC'), new \DateTimeImmutable(self::MIDI));
        $repository->enregistrer($salle);
        $salle->renommer($this->joueur(2), Pseudo::depuis('Bruno le grand'));
        $repository->enregistrer($salle);
        // Et qu'on enregistre une troisieme fois sans rien changer
        $repository->enregistrer($salle);

        // Then trois evenements, seq 1, 2, 3 sans trou, et le compteur de la salle vaut 3
        $lignes = $this->connexion()->fetchAllAssociative('SELECT seq, type, donnees FROM evenement_salle WHERE salle_id = :s ORDER BY seq', ['s' => ControlledUuidGenerator::identifiant(100)]);
        self::assertSame([1, 2, 3], array_map(static fn (array $l): int => Colonne::entier($l['seq']), $lignes));
        self::assertSame(['membre.arrive', 'membre.arrive', 'membre.renomme'], array_map(static fn (array $l): string => Colonne::texte($l['type']), $lignes));
        self::assertEquals(['membreId' => 'MEMBREAC', 'pseudo' => 'Bruno le grand'], json_decode(Colonne::texte($lignes[2]['donnees']), true, 512, \JSON_THROW_ON_ERROR));
        self::assertSame(3, Colonne::entier($this->connexion()->fetchOne('SELECT derniere_seq FROM salle WHERE code = :c', ['c' => 'K7M2QX'])));
    }

    public function testLeJournalNeGardeQueLesDerniersEvenementsEtSeqNeRecommencePas(): void
    {
        // Given une salle ou 502 changements de pseudo ont eu lieu (un par aller-retour)
        $repository = $this->repository();
        $repository->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());
        $salle = $repository->trouverCourante($this->joueur(1));
        self::assertNotNull($salle);
        for ($i = 0; $i < SallePostgreSQLRepository::EVENEMENTS_GARDES + 2; ++$i) {
            $salle->renommer($this->joueur(1), Pseudo::depuis('Lea'.(0 === $i % 2 ? 'A' : 'B')));
            $repository->enregistrer($salle);
        }

        // Then seuls les 500 derniers sont gardes (seq 3 a 502), le compteur continue
        self::assertSame(SallePostgreSQLRepository::EVENEMENTS_GARDES, $this->compter('evenement_salle'));
        self::assertSame(3, Colonne::entier($this->connexion()->fetchOne('SELECT min(seq) FROM evenement_salle')));
        self::assertSame(502, Colonne::entier($this->connexion()->fetchOne('SELECT max(seq) FROM evenement_salle')));
        self::assertSame(502, Colonne::entier($this->connexion()->fetchOne('SELECT derniere_seq FROM salle')));
    }

    public function testSupprimerUneSalleEmporteSonJournal(): void
    {
        $repository = $this->repository();
        $salle = Salle::creer(SalleId::depuis(ControlledUuidGenerator::identifiant(100)), CodeSalle::depuis('K7M2QX'), $this->joueur(1), MembreId::depuis('MEMBREAB'), Pseudo::depuis('Lea'), new \DateTimeImmutable(self::MIDI));
        $repository->enregistrer($salle);
        self::assertSame(1, $this->compter('evenement_salle'));

        $repository->supprimer($salle);

        self::assertSame(0, $this->compter('evenement_salle'));
    }

    public function testLaPartieEnCoursSEcritSurUneSalleDejaEnregistreeEtEstRetrouvee(): void
    {
        // Given une salle enregistree sans partie
        $repository = $this->repository();
        $repository->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build());

        // When l'hote lance une partie et la salle est reenregistree
        $salle = $repository->trouverParCode(CodeSalle::depuis('K7M2QX'), new \DateTimeImmutable(self::MIDI));
        self::assertNotNull($salle);
        self::assertNull($salle->partie());
        $salle->lancerPartie(JoueurId::depuis(ControlledUuidGenerator::identifiant(1)), 'dessine-des-mots', ControlledUuidGenerator::identifiant(9));
        $repository->enregistrer($salle);

        // Then on retrouve la partie, et le journal porte l'evenement de lancement
        $relue = $repository->trouverParCode(CodeSalle::depuis('K7M2QX'), new \DateTimeImmutable(self::MIDI));
        self::assertSame(['dessine-des-mots', ControlledUuidGenerator::identifiant(9)], [$relue?->partie()?->jeu, $relue?->partie()?->id]);
        self::assertSame(
            ['partie.lancee'],
            $this->connexion()->fetchFirstColumn('SELECT type FROM evenement_salle WHERE salle_id = :s ORDER BY seq', ['s' => ControlledUuidGenerator::identifiant(100)]),
        );
    }

    public function testLaSalleSeRetrouveParSaPartieMemeExpireeEtLaFinDePartieLaLibere(): void
    {
        // Given une salle creee a 4 h (expiree a midi) qui jouait la partie 9, et une autre qui joue la partie 8
        $repository = $this->repository();
        $repository->enregistrer(SalleBuilder::uneSalle()->avecId(100)->avecCode('AAAAAA')->creeLe('2026-12-20T04:00:00+00:00')->avecMembre(1, 'Lea')->avecPartie('dessine-des-mots', 9)->build());
        $repository->enregistrer(SalleBuilder::uneSalle()->avecId(101)->avecCode('BBBBBB')->avecMembre(2, 'Bruno')->avecPartie('dessine-des-mots', 8)->build());

        // When on cherche par partie
        $salle = $repository->trouverParPartie(ControlledUuidGenerator::identifiant(9));

        // Then c'est la bonne, meme expiree ; une partie inconnue ne rend rien
        self::assertNotNull($salle);
        self::assertSame('AAAAAA', $salle->code()->valeur());
        self::assertNull($repository->trouverParPartie(ControlledUuidGenerator::identifiant(404)));

        // When la partie est terminee et la salle reenregistree
        self::assertTrue($salle->terminerPartie(ControlledUuidGenerator::identifiant(9)));
        $repository->enregistrer($salle);

        // Then plus aucune salle ne la porte, l'autre salle garde la sienne, et le journal annonce la fin
        self::assertNull($repository->trouverParPartie(ControlledUuidGenerator::identifiant(9)));
        self::assertNotNull($repository->trouverParPartie(ControlledUuidGenerator::identifiant(8)));
        self::assertSame(
            ['partie.terminee'],
            $this->connexion()->fetchFirstColumn('SELECT type FROM evenement_salle WHERE salle_id = :s ORDER BY seq', ['s' => ControlledUuidGenerator::identifiant(100)]),
        );
    }

    private function repository(): SallePostgreSQLRepository
    {
        return new SallePostgreSQLRepository($this->connexion(), new FrozenClock(self::MIDI));
    }

    private function joueur(int $numero): JoueurId
    {
        return JoueurId::depuis(ControlledUuidGenerator::identifiant($numero));
    }
}
