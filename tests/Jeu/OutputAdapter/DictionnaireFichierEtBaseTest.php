<?php

declare(strict_types=1);

namespace App\Tests\Jeu\OutputAdapter;

use App\Jeu\Infrastructure\Jeux\DessineDesMots\ChoixDeMotsPostgreSQL;
use App\Jeu\Infrastructure\Jeux\DessineDesMots\DictionnaireFichierEtBase;
use App\Tests\Helper\Base\DatabaseTestCase;

/** Le fichier de depart (cree par le test) et la vraie table `mot_choix` : poids effectif = poids du fichier + choix. */
final class DictionnaireFichierEtBaseTest extends DatabaseTestCase
{
    private string $fichier = '';

    protected function tearDown(): void
    {
        if ('' !== $this->fichier && is_file($this->fichier)) {
            unlink($this->fichier);
        }
        parent::tearDown();
    }

    public function testLePoidsEffectifEstCeluiDuFichierPlusLesChoix(): void
    {
        // Given un fichier de trois mots (« chien » deja a 4) et deux choix de « chat », un de « chien »
        $dictionnaire = $this->dictionnaire('[{"mot":"chat","poids":1},{"mot":"chien","poids":4},{"mot":"jet-ski","poids":1}]');
        $choix = new ChoixDeMotsPostgreSQL($this->connexion());
        $choix->incrementer('chat');
        $choix->incrementer('chat');
        $choix->incrementer('chien');

        // Then chat 3, chien 5, jet-ski 1 ; l'ordre du fichier est garde ; le poids de depart ne bouge pas
        self::assertSame(['chat' => 3, 'chien' => 5, 'jet-ski' => 1], $dictionnaire->poids());
        self::assertSame(['chat' => 1, 'chien' => 4, 'jet-ski' => 1], $dictionnaire->poidsDeDepart());
        self::assertTrue($dictionnaire->connait('jet-ski'));
        self::assertFalse($dictionnaire->connait('licorne'));
    }

    public function testUnChoixDUnMotQuiNEstPlusAuFichierEstIgnore(): void
    {
        $dictionnaire = $this->dictionnaire('[{"mot":"chat","poids":1}]');
        (new ChoixDeMotsPostgreSQL($this->connexion()))->incrementer('disparu');

        self::assertSame(['chat' => 1], $dictionnaire->poids());
    }

    public function testLeFichierEstLuUneSeuleFoisParProcessus(): void
    {
        // Given un dictionnaire deja lu, dont le fichier est ensuite supprime
        $dictionnaire = $this->dictionnaire('[{"mot":"chat","poids":1}]');
        self::assertSame(['chat' => 1], $dictionnaire->poidsDeDepart());
        unlink($this->fichier);

        // Then il repond encore, depuis sa memoire
        self::assertSame(['chat' => 1], $dictionnaire->poids());
    }

    public function testDesEntreesMalFormeesSontIgnoreesSansCasserLeJeu(): void
    {
        $dictionnaire = $this->dictionnaire('[{"mot":"chat","poids":1},"pas un objet",{"mot":12,"poids":1},{"mot":"chien"}]');

        self::assertSame(['chat' => 1], $dictionnaire->poidsDeDepart());
    }

    private function dictionnaire(string $contenu): DictionnaireFichierEtBase
    {
        $fichier = tempnam(sys_get_temp_dir(), 'mots');
        self::assertIsString($fichier);
        file_put_contents($fichier, $contenu);
        $this->fichier = $fichier;

        return new DictionnaireFichierEtBase($fichier, $this->connexion());
    }
}
