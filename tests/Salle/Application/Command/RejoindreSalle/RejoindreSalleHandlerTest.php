<?php

declare(strict_types=1);

namespace App\Tests\Salle\Application\Command\RejoindreSalle;

use App\Salle\Application\Command\RejoindreSalle\RejoindreSalleCommand;
use App\Salle\Application\Command\RejoindreSalle\RejoindreSalleHandler;
use App\Salle\Domain\Exception\SalleException;
use App\Salle\Domain\Service\QuitterLaSalleCourante;
use App\Tests\Helper\Builder\SalleBuilder;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryRepository\SalleInMemoryRepository;
use App\Tests\Helper\Random\SeededRandomSource;
use App\Tests\Helper\Spy\ProlongationJoueurSpy;
use App\Salle\Domain\Model\MembreId;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RejoindreSalleHandlerTest extends TestCase
{
    private SalleInMemoryRepository $salles;
    private ProlongationJoueurSpy $prolongation;
    private FrozenClock $horloge;

    protected function setUp(): void
    {
        $this->salles = new SalleInMemoryRepository();
        $this->prolongation = new ProlongationJoueurSpy();
        $this->horloge = new FrozenClock('2026-12-20T12:00:00+00:00');
    }

    public function testRejointUneSalleParSonCodeMemeEnMinusculesEtProlongeLeJoueur(): void
    {
        // Given Lea dans une salle
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());

        // When Bruno rejoint avec le code en minuscules
        $this->handler()(new RejoindreSalleCommand('k7m2qx', ControlledUuidGenerator::identifiant(2), 'Bruno'));

        // Then il est membre, non hote, et prolonge jusqu'a la fin de la salle
        self::assertSame(['Lea', 'Bruno'], $this->salles->pseudos('K7M2QX'));
        self::assertSame('Lea', $this->salles->hote('K7M2QX'));
        self::assertEquals([[ControlledUuidGenerator::identifiant(2), new \DateTimeImmutable('2026-12-20T20:00:00+00:00')]], $this->prolongation->appels());

        // Et un evenement d'arrivee porte son identifiant public (tire par RandomSource), jamais son uuid
        $evenements = $this->salles->evenements('K7M2QX');
        self::assertCount(1, $evenements);
        self::assertSame('membre.arrive', $evenements[0]->type());
        $id = MembreId::tirer(new SeededRandomSource(1))->valeur();
        self::assertSame(['membre' => ['id' => $id, 'pseudo' => 'Bruno', 'estHote' => false]], $evenements[0]->donnees());
        self::assertStringNotContainsString(ControlledUuidGenerator::identifiant(2), json_encode($evenements[0]->donnees(), \JSON_THROW_ON_ERROR));
    }

    public function testLeRetourDUnMembreNeChangeRienEtIgnoreLePseudoEnvoye(): void
    {
        // Given Bruno deja dans la salle
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build());
        $avant = $this->salles->nombreDEnregistrements();

        // When il revient apres un rafraichissement, avec un autre pseudo, puis avec un pseudo invalide
        $this->handler()(new RejoindreSalleCommand('K7M2QX', ControlledUuidGenerator::identifiant(2), 'Zoe'));
        $this->handler()(new RejoindreSalleCommand('K7M2QX', ControlledUuidGenerator::identifiant(2), 'a'));

        // Then son pseudo d'origine est garde, rien n'est reecrit, personne n'est prolonge
        self::assertSame(['Lea', 'Bruno'], $this->salles->pseudos('K7M2QX'));
        self::assertSame($avant, $this->salles->nombreDEnregistrements());
        self::assertSame([], $this->prolongation->appels());
        self::assertSame([], $this->salles->evenements('K7M2QX'));
    }

    public function testLeJoueurQuitteSonAncienneSalleEnEnRejoignantUneAutre(): void
    {
        // Given Bruno dans une salle avec Chloe, et Lea dans une autre
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecCode('AAAAAA')->avecMembre(2, 'Bruno')->avecMembre(3, 'Chloe')->build());
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecId(101)->avecMembre(1, 'Lea')->build());

        // When Bruno (hote de la premiere) rejoint la salle de Lea
        $this->handler()(new RejoindreSalleCommand('K7M2QX', ControlledUuidGenerator::identifiant(2), 'Bruno'));

        // Then il n'est plus dans l'ancienne, ou Chloe devient hote ; il est dans la nouvelle
        self::assertSame(['Chloe'], $this->salles->pseudos('AAAAAA'));
        self::assertSame('Chloe', $this->salles->hote('AAAAAA'));
        self::assertSame(['Lea', 'Bruno'], $this->salles->pseudos('K7M2QX'));
    }

    public function testUneSallePleineRefuseEtLAncienneSalleResteIntacte(): void
    {
        // Given une salle de 8 et Zoe dans une autre salle, avec Yan
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->pleine()->build());
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecId(101)->avecCode('AAAAAA')->avecMembre(50, 'Zoe')->avecMembre(51, 'Yan')->build());
        $avant = $this->salles->nombreDEnregistrements();

        // When Zoe tente d'entrer dans la salle pleine
        $this->attendre('SALLE_PLEINE', fn () => $this->handler()(new RejoindreSalleCommand('K7M2QX', ControlledUuidGenerator::identifiant(50), 'Zoe')));

        // Then elle reste dans la sienne, rien n'a ete ecrit ni prolonge
        self::assertSame(['Zoe', 'Yan'], $this->salles->pseudos('AAAAAA'));
        self::assertSame($avant, $this->salles->nombreDEnregistrements());
        self::assertSame([], $this->prolongation->appels());
        self::assertSame([], $this->salles->evenements('K7M2QX'));
    }

    public function testUnPseudoDejaPrisRefuseEtLAncienneSalleResteIntacte(): void
    {
        // Given Lea dans une salle, et Bruno dans une autre avec Yan
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecId(101)->avecCode('AAAAAA')->avecMembre(2, 'Bruno')->avecMembre(3, 'Yan')->build());

        // When Bruno tente d'entrer chez Lea avec le pseudo « lea »
        $this->attendre('PSEUDO_DEJA_PRIS', fn () => $this->handler()(new RejoindreSalleCommand('K7M2QX', ControlledUuidGenerator::identifiant(2), 'lea')));

        // Then il reste dans la sienne ; il peut reessayer avec un autre pseudo sans repartir de zero
        self::assertSame(['Bruno', 'Yan'], $this->salles->pseudos('AAAAAA'));
        $this->handler()(new RejoindreSalleCommand('K7M2QX', ControlledUuidGenerator::identifiant(2), 'Lea2'));
        self::assertSame(['Lea', 'Lea2'], $this->salles->pseudos('K7M2QX'));
        self::assertSame(['Yan'], $this->salles->pseudos('AAAAAA'));
    }

    public function testUnPseudoInvalideEstRefuse(): void
    {
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());

        $this->attendre('PSEUDO_INVALIDE', fn () => $this->handler()(new RejoindreSalleCommand('K7M2QX', ControlledUuidGenerator::identifiant(2), null)));
        self::assertSame(['Lea'], $this->salles->pseudos('K7M2QX'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function codesIntrouvables(): iterable
    {
        yield 'code inconnu' => ['ZZZZZZ'];
        yield 'code mal forme' => ['abc'];
        yield 'vide' => [''];
    }

    #[DataProvider('codesIntrouvables')]
    public function testUnCodeInconnuOuMalFormeEstIntrouvable(string $code): void
    {
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());

        $this->attendre('SALLE_INTROUVABLE', fn () => $this->handler()(new RejoindreSalleCommand($code, ControlledUuidGenerator::identifiant(2), 'Bruno')));
    }

    public function testUneSalleExpireeEstIntrouvable(): void
    {
        // Given une salle creee a midi, et 8 h plus tard
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());
        $this->horloge->avancerDe('8 hours');

        // Then elle n'existe plus pour personne
        $this->attendre('SALLE_INTROUVABLE', fn () => $this->handler()(new RejoindreSalleCommand('K7M2QX', ControlledUuidGenerator::identifiant(2), 'Bruno')));
    }

    public function testLeJoueurPeutQuitterUneAncienneSalleExpireePourEnRejoindreUneAutre(): void
    {
        // Given Bruno dans une salle creee a 4 h, desormais expiree, et Lea dans une salle recente
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecCode('AAAAAA')->creeLe('2026-12-20T03:00:00+00:00')->avecMembre(2, 'Bruno')->build());
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecId(101)->avecMembre(1, 'Lea')->build());

        // When Bruno rejoint la salle de Lea
        $this->handler()(new RejoindreSalleCommand('K7M2QX', ControlledUuidGenerator::identifiant(2), 'Bruno'));

        // Then il est chez Lea et plus dans l'ancienne
        self::assertSame(['Lea', 'Bruno'], $this->salles->pseudos('K7M2QX'));
        self::assertNull($this->salles->lire('AAAAAA'));
    }

    private function attendre(string $code, callable $action): void
    {
        try {
            $action();
            self::fail($code.' attendu.');
        } catch (SalleException $exception) {
            self::assertSame($code, $exception->codeErreur());
        }
    }

    private function handler(): RejoindreSalleHandler
    {
        return new RejoindreSalleHandler($this->salles, new QuitterLaSalleCourante($this->salles), $this->prolongation, $this->horloge, new SeededRandomSource(1));
    }
}
