<?php

declare(strict_types=1);

namespace App\Tests\Jeu\OutputAdapter;

use App\Jeu\Infrastructure\Jeux\DessineDesMots\ChoixDeMotsPostgreSQL;
use App\Tests\Helper\Base\DatabaseTestCase;

final class ChoixDeMotsPostgreSQLTest extends DatabaseTestCase
{
    public function testChaqueChoixAjouteUnAuCompteurDuMot(): void
    {
        // When « chat » est choisi trois fois et « chien » une fois
        $choix = new ChoixDeMotsPostgreSQL($this->connexion());
        foreach (['chat', 'chat', 'chien', 'chat'] as $mot) {
            $choix->incrementer($mot);
        }

        // Then un compteur par mot
        self::assertEquals(['chat' => 3, 'chien' => 1], $this->connexion()->fetchAllKeyValue('SELECT mot, nombre FROM mot_choix'));
    }

    public function testSolderRemetToutAZeroEtRendLeNombreDeMots(): void
    {
        // Given deux mots choisis
        $choix = new ChoixDeMotsPostgreSQL($this->connexion());
        $choix->incrementer('chat');
        $choix->incrementer('chien');

        // When on solde
        $efface = $choix->solder();

        // Then plus aucun compteur, et deux mots effaces
        self::assertSame(2, $efface);
        self::assertSame(0, $this->compter('mot_choix'));
    }
}
