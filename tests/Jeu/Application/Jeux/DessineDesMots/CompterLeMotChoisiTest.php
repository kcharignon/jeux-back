<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Application\Jeux\DessineDesMots;

use App\Jeu\Application\Jeux\DessineDesMots\CompterLeMotChoisi;
use App\Jeu\Domain\Model\EvenementDeJeu;
use App\Tests\Helper\Jeu\ChoixDeMotsEnMemoire;
use App\Tests\Helper\Jeu\DictionnaireEnMemoire;
use PHPUnit\Framework\TestCase;

final class CompterLeMotChoisiTest extends TestCase
{
    private ChoixDeMotsEnMemoire $choix;
    private CompterLeMotChoisi $ecouteur;

    protected function setUp(): void
    {
        $this->choix = new ChoixDeMotsEnMemoire();
        $this->ecouteur = new CompterLeMotChoisi(new DictionnaireEnMemoire(['abricot' => 1, 'jet-ski' => 1]), $this->choix);
    }

    public function testUnMotChoisiVolontairementPeseUnPeuPlus(): void
    {
        $this->ecouteur->surEvenement('dessine-des-mots', new EvenementDeJeu('mot.choisi', ['mot' => 'abricot', 'automatique' => false], 'MEMBREAB'));
        $this->ecouteur->surEvenement('dessine-des-mots', new EvenementDeJeu('mot.choisi', ['mot' => 'abricot', 'automatique' => false], 'MEMBREAC'));

        self::assertSame(['abricot' => 2], $this->choix->compteurs());
    }

    public function testLeMotPrisDOfficeNeCompteJamais(): void
    {
        $this->ecouteur->surEvenement('dessine-des-mots', new EvenementDeJeu('mot.choisi', ['mot' => 'abricot', 'automatique' => true], 'MEMBREAB'));

        self::assertSame([], $this->choix->compteurs());
    }

    public function testRienDAutreNeCompte(): void
    {
        // Un autre evenement, un autre jeu, un mot inconnu, un evenement sans mot ni indication : rien
        $this->ecouteur->surEvenement('dessine-des-mots', new EvenementDeJeu('phase.dessin', ['mot' => 'abricot', 'automatique' => false]));
        $this->ecouteur->surEvenement('comptage', new EvenementDeJeu('mot.choisi', ['mot' => 'abricot', 'automatique' => false]));
        $this->ecouteur->surEvenement('dessine-des-mots', new EvenementDeJeu('mot.choisi', ['mot' => 'licorne', 'automatique' => false]));
        $this->ecouteur->surEvenement('dessine-des-mots', new EvenementDeJeu('mot.choisi', ['mot' => 12, 'automatique' => false]));
        $this->ecouteur->surEvenement('dessine-des-mots', new EvenementDeJeu('mot.choisi', ['mot' => 'abricot']));

        self::assertSame([], $this->choix->compteurs());
    }
}
