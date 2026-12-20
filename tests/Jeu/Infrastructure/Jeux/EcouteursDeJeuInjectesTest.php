<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Infrastructure\Jeux;

use App\Jeu\Application\Port\EcouteurDEvenementsDeJeu;
use App\Jeu\Domain\Model\EvenementDeJeu;
use App\Jeu\Infrastructure\Jeux\EcouteursDeJeuInjectes;
use PHPUnit\Framework\TestCase;

final class EcouteursDeJeuInjectesTest extends TestCase
{
    public function testChaqueEcouteurRecoitChaqueEvenementDansLOrdre(): void
    {
        // Given deux ecouteurs qui notent ce qu'ils recoivent dans un meme carnet
        $carnet = new \ArrayObject();
        $ecouteur = static fn (string $nom): EcouteurDEvenementsDeJeu => new class($nom, $carnet) implements EcouteurDEvenementsDeJeu {
            /** @param \ArrayObject<int, string> $carnet */
            public function __construct(private readonly string $nom, private readonly \ArrayObject $carnet)
            {
            }

            public function surEvenement(string $jeu, EvenementDeJeu $evenement): void
            {
                $this->carnet[] = $this->nom.':'.$jeu.':'.$evenement->type;
            }
        };

        // When un evenement est annonce
        (new EcouteursDeJeuInjectes([$ecouteur('A'), $ecouteur('B')]))->annoncer('dessine-des-mots', new EvenementDeJeu('mot.choisi', []));

        // Then les deux l'ont recu, dans l'ordre de declaration
        self::assertSame(['A:dessine-des-mots:mot.choisi', 'B:dessine-des-mots:mot.choisi'], $carnet->getArrayCopy());
    }
}
