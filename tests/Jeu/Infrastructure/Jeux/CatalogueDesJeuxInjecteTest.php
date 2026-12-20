<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Infrastructure\Jeux;

use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Infrastructure\Jeux\CatalogueDesJeuxInjecte;
use App\Tests\Helper\Jeu\MiniJeuDeComptage;
use PHPUnit\Framework\TestCase;

final class CatalogueDesJeuxInjecteTest extends TestCase
{
    public function testTrouveUnJeuParSonIdentifiantEtLesListeTous(): void
    {
        // Given un catalogue d'un jeu
        $jeu = new MiniJeuDeComptage();
        $catalogue = new CatalogueDesJeuxInjecte([$jeu]);

        // Then on le trouve par son identifiant, et il est dans la liste
        self::assertSame($jeu, $catalogue->trouver('comptage'));
        self::assertSame([$jeu], $catalogue->tous());
    }

    public function testUnJeuInconnuEstRefuse(): void
    {
        $this->expectExceptionObject(PartieException::jeuInconnu());
        (new CatalogueDesJeuxInjecte([]))->trouver('poker');
    }
}
