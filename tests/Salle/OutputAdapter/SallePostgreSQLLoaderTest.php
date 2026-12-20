<?php

declare(strict_types=1);

namespace App\Tests\Salle\OutputAdapter;

use App\Salle\Infrastructure\Loader\SallePostgreSQLLoader;
use App\Salle\Infrastructure\Repository\SallePostgreSQLRepository;
use App\Tests\Helper\Base\DatabaseTestCase;
use App\Tests\Helper\Builder\SalleBuilder;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;

final class SallePostgreSQLLoaderTest extends DatabaseTestCase
{
    private const A_13_H = '2026-12-20T13:00:00+00:00';

    public function testLaSalleEstLueDansLOrdreDArriveeAvecEstMoiPourLeSeulDemandeur(): void
    {
        // Given une salle de trois, creee par le test
        $this->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Léa')->avecMembre(2, 'Bruno')->avecMembre(3, 'Chloé')->build());

        // When Bruno la lit par son code
        $dto = $this->loader()->lireParCode('K7M2QX', ControlledUuidGenerator::identifiant(2), new \DateTimeImmutable(self::A_13_H));

        // Then code, capacite, expiration UTC et joueurs dans l'ordre ; seul Bruno est « moi » ; Lea est hote
        self::assertNotNull($dto);
        self::assertSame('K7M2QX', $dto->code);
        self::assertSame(8, $dto->capacite);
        self::assertSame('2026-12-20T20:00:00+00:00', $dto->expireLe);
        self::assertSame(['Léa', 'Bruno', 'Chloé'], array_map(static fn ($j): string => $j->pseudo, $dto->joueurs));
        self::assertSame([false, true, false], array_map(static fn ($j): bool => $j->estMoi, $dto->joueurs));
        self::assertSame([true, false, false], array_map(static fn ($j): bool => $j->estHote, $dto->joueurs));
        self::assertSame(['MEMBREAB', 'MEMBREAC', 'MEMBREAD'], array_map(static fn ($j): string => $j->id, $dto->joueurs));
        self::assertSame(0, $dto->seq, 'une salle chargee par le builder n\'a encore aucun evenement');
        self::assertTrue($dto->demandeurEstMembre());
    }

    public function testUnNonMembreVoitLaSalleSansEtreMoiEtLeDtoNePorteAucunIdentifiant(): void
    {
        $this->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build());

        $dto = $this->loader()->lireParCode('K7M2QX', ControlledUuidGenerator::identifiant(9), new \DateTimeImmutable(self::A_13_H));

        self::assertNotNull($dto);
        self::assertFalse($dto->demandeurEstMembre());
        $json = json_encode($dto, JSON_THROW_ON_ERROR);
        $decode = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($decode);
        self::assertSame(['code', 'capacite', 'expireLe', 'seq', 'joueurs', 'partie'], array_keys($decode));
        self::assertStringNotContainsString('018f0000', $json);
    }

    public function testLeCodeSaisiEnMinusculesEstTrouveEtUnCodeMalFormeNeTrouveRien(): void
    {
        $this->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());
        $joueur = ControlledUuidGenerator::identifiant(1);
        $maintenant = new \DateTimeImmutable(self::A_13_H);

        self::assertSame('K7M2QX', $this->loader()->lireParCode('k7m2qx', $joueur, $maintenant)?->code);
        // y compris un code qu'un `char(6)` accepterait avec un espace final, ou avec un retour a la ligne
        self::assertNull($this->loader()->lireParCode('K7M2QX ', $joueur, $maintenant));
        self::assertNull($this->loader()->lireParCode("K7M2QX\n", $joueur, $maintenant));
        self::assertNull($this->loader()->lireParCode('abc', $joueur, $maintenant));
    }

    public function testUneSalleExpireeOuInconnueDonneNull(): void
    {
        $this->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());

        // a 20 h pile (exclusif), et un code inconnu
        self::assertNull($this->loader()->lireParCode('K7M2QX', ControlledUuidGenerator::identifiant(1), new \DateTimeImmutable('2026-12-20T20:00:00+00:00')));
        self::assertNull($this->loader()->lireParCode('ZZZZZZ', ControlledUuidGenerator::identifiant(1), new \DateTimeImmutable(self::A_13_H)));
    }

    public function testLaSalleCouranteEstCelleDuJoueurOuNull(): void
    {
        // Given Lea dans une salle, Eve dans une autre
        $this->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build());
        $this->enregistrer(SalleBuilder::uneSalle()->avecId(101)->avecCode('AAAAAA')->avecMembre(5, 'Eve')->build());
        $loader = $this->loader();

        // When on lit la salle courante de Bruno, d'Eve, d'un inconnu, et de Bruno quand sa salle a expire
        $bruno = $loader->lireCourante(ControlledUuidGenerator::identifiant(2), new \DateTimeImmutable(self::A_13_H));
        $eve = $loader->lireCourante(ControlledUuidGenerator::identifiant(5), new \DateTimeImmutable(self::A_13_H));
        $inconnu = $loader->lireCourante(ControlledUuidGenerator::identifiant(9), new \DateTimeImmutable(self::A_13_H));
        $expiree = $loader->lireCourante(ControlledUuidGenerator::identifiant(2), new \DateTimeImmutable('2026-12-20T20:00:00+00:00'));

        // Then chacun sa salle (et jamais celle d'un autre), rien pour un inconnu ou apres expiration
        self::assertSame('K7M2QX', $bruno?->code);
        self::assertSame([false, true], array_map(static fn ($j): bool => $j->estMoi, $bruno->joueurs));
        self::assertSame('AAAAAA', $eve?->code);
        self::assertNull($inconnu);
        self::assertNull($expiree);
    }

    public function testLaPartieEnCoursEstLueAvecSonJeuEtSonIdentifiant(): void
    {
        // Given une salle qui joue, et une autre qui ne joue pas
        $this->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecPartie('dessine-des-mots', 9)->build());
        $this->enregistrer(SalleBuilder::uneSalle()->avecId(101)->avecCode('M7K2QX')->avecMembre(2, 'Bruno')->build());
        $maintenant = new \DateTimeImmutable(self::A_13_H);

        // When on les lit
        $joue = $this->loader()->lireParCode('K7M2QX', ControlledUuidGenerator::identifiant(1), $maintenant);
        $ne_joue_pas = $this->loader()->lireParCode('M7K2QX', ControlledUuidGenerator::identifiant(2), $maintenant);

        // Then la premiere porte sa partie, la seconde null
        self::assertSame(['dessine-des-mots', ControlledUuidGenerator::identifiant(9)], [$joue?->partie?->jeu, $joue?->partie?->id]);
        self::assertNull($ne_joue_pas?->partie);
    }

    private function loader(): SallePostgreSQLLoader
    {
        return new SallePostgreSQLLoader($this->connexion());
    }

    private function enregistrer(\App\Salle\Domain\Model\Salle $salle): void
    {
        (new SallePostgreSQLRepository($this->connexion(), new FrozenClock('2026-12-20T12:00:00+00:00')))->enregistrer($salle);
    }
}
