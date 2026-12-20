<?php

declare(strict_types=1);

namespace App\Tests\Salle\OutputAdapter;

use App\Salle\Domain\Model\CodeSalle;
use App\Salle\Domain\Model\JoueurId;
use App\Salle\Domain\Model\Pseudo;
use App\Salle\Infrastructure\Repository\SallePostgreSQLRepository;
use App\Tests\Helper\Base\DatabaseTestCase;
use App\Tests\Helper\Builder\SalleBuilder;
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
            "INSERT INTO membre_salle (salle_id, joueur_id, pseudo, cle_pseudo, rejoint_le, est_hote) VALUES (:salle, :joueur, 'Bruno', 'bruno', '2026-12-20 12:01:00', true)",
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
        $apres->rejoindre($this->joueur(4), Pseudo::depuis('Bruno'), new \DateTimeImmutable(self::MIDI));
        $repository->enregistrer($apres);
        self::assertSame(4, $this->compter('membre_salle'));
    }

    private function repository(): SallePostgreSQLRepository
    {
        return new SallePostgreSQLRepository($this->connexion());
    }

    private function joueur(int $numero): JoueurId
    {
        return JoueurId::depuis(ControlledUuidGenerator::identifiant($numero));
    }
}
