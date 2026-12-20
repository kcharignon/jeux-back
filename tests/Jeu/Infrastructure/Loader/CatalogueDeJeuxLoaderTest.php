<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Infrastructure\Loader;

use App\Jeu\Infrastructure\Jeux\CatalogueDesJeuxInjecte;
use App\Jeu\Infrastructure\Loader\CatalogueDeJeuxLoader;
use App\Tests\Helper\Jeu\MiniJeuDeComptage;
use PHPUnit\Framework\TestCase;

final class CatalogueDeJeuxLoaderTest extends TestCase
{
    public function testDecritChaqueJeuParSonIdentifiantSonNomEtSesBornes(): void
    {
        // When on liste un catalogue d'un jeu
        $jeux = (new CatalogueDeJeuxLoader(new CatalogueDesJeuxInjecte([new MiniJeuDeComptage()])))->lister();

        // Then le DTO porte ce que le contrat promet
        self::assertCount(1, $jeux);
        self::assertSame(['comptage', 'Comptage', 2, 4], [$jeux[0]->id, $jeux[0]->nom, $jeux[0]->joueursMin, $jeux[0]->joueursMax]);
    }
}
