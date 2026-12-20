<?php

declare(strict_types=1);

namespace App\Tests\Salle\Domain\Service;

use App\Salle\Domain\Model\JoueurId;
use App\Salle\Domain\Service\QuitterLaSalleCourante;
use App\Tests\Helper\Builder\SalleBuilder;
use App\Tests\Helper\InMemoryRepository\SalleInMemoryRepository;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class QuitterLaSalleCouranteTest extends TestCase
{
    public function testLeJoueurQuitteSaSalleQuiResteAvecLesAutres(): void
    {
        // Given Lea (hote) et Bruno dans une salle
        $salles = new SalleInMemoryRepository();
        $salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build());

        // When Lea quitte sa salle courante
        (new QuitterLaSalleCourante($salles))->quitter(JoueurId::depuis(ControlledUuidGenerator::identifiant(1)));

        // Then Bruno reste, hote
        self::assertSame(['Bruno'], $salles->pseudos('K7M2QX'));
        self::assertSame('Bruno', $salles->hote('K7M2QX'));
    }

    public function testLeDernierQuiPartSupprimeLaSalle(): void
    {
        $salles = new SalleInMemoryRepository();
        $salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());

        (new QuitterLaSalleCourante($salles))->quitter(JoueurId::depuis(ControlledUuidGenerator::identifiant(1)));

        self::assertSame(0, $salles->nombreDeSalles());
    }

    public function testUnJoueurSansSalleOuDansUneSalleExpireeNeFaitPasDErreur(): void
    {
        // Given une salle ou le joueur 1 est seul, et un joueur 9 qui n'est nulle part
        $salles = new SalleInMemoryRepository();
        $salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());
        $service = new QuitterLaSalleCourante($salles);

        // When le joueur 9 « quitte »
        $service->quitter(JoueurId::depuis(ControlledUuidGenerator::identifiant(9)));

        // Then la salle des autres est intacte
        self::assertSame(['Lea'], $salles->pseudos('K7M2QX'));
    }
}
