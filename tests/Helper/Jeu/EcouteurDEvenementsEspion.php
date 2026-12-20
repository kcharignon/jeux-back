<?php

declare(strict_types=1);

namespace App\Tests\Helper\Jeu;

use App\Jeu\Application\Port\EcouteursDeJeu;
use App\Jeu\Domain\Model\EvenementDeJeu;

/** Double des ecouteurs : garde les evenements annonces, dans l'ordre, avec le jeu. */
final class EcouteurDEvenementsEspion implements EcouteursDeJeu
{
    /** @var list<array{jeu: string, type: string}> */
    private array $recus = [];

    public function annoncer(string $jeu, EvenementDeJeu $evenement): void
    {
        $this->recus[] = ['jeu' => $jeu, 'type' => $evenement->type];
    }

    /** @return list<array{jeu: string, type: string}> */
    public function recus(): array
    {
        return $this->recus;
    }
}
