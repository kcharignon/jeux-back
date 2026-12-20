<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Application\Command\ChoisirMot;

use App\Jeu\Application\Command\ChoisirMot\ChoisirMotCommand;
use App\Jeu\Application\Command\ChoisirMot\ChoisirMotHandler;
use App\Tests\Helper\Jeu\ChoixDeMotsEnMemoire;
use App\Tests\Helper\Jeu\DictionnaireEnMemoire;
use PHPUnit\Framework\TestCase;

final class ChoisirMotHandlerTest extends TestCase
{
    public function testLeMotChoisiPrendUnDePoidsEtUnSeulParChoix(): void
    {
        // Given un dictionnaire ou « chat » pese 1
        $choix = new ChoixDeMotsEnMemoire();
        $dictionnaire = new DictionnaireEnMemoire(['chat' => 1, 'chien' => 1], $choix);
        $handler = new ChoisirMotHandler($dictionnaire, $choix);

        // When un dessinateur choisit « chat », puis un autre le choisit aussi
        $handler(new ChoisirMotCommand('chat'));
        self::assertSame(['chat' => 2, 'chien' => 1], $dictionnaire->poids());
        $handler(new ChoisirMotCommand('chat'));

        // Then +1 par choix, les autres mots ne bougent pas
        self::assertSame(['chat' => 3, 'chien' => 1], $dictionnaire->poids());
    }

    public function testUnMotHorsDictionnaireNeSEnregistrePas(): void
    {
        $choix = new ChoixDeMotsEnMemoire();
        $handler = new ChoisirMotHandler(new DictionnaireEnMemoire(['chat' => 1], $choix), $choix);

        try {
            $handler(new ChoisirMotCommand('licorne'));
            self::fail('Un mot inconnu doit etre refuse.');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $choix->compteurs());
        }
    }
}
