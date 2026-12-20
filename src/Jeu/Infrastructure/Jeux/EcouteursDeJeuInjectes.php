<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Jeux;

use App\Jeu\Application\Port\EcouteurDEvenementsDeJeu;
use App\Jeu\Application\Port\EcouteursDeJeu;
use App\Jeu\Domain\Model\EvenementDeJeu;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Les ecouteurs declares par les jeux (etiquette `app.jeu.ecouteur`), appeles dans l'ordre de leur declaration. */
final readonly class EcouteursDeJeuInjectes implements EcouteursDeJeu
{
    /** @param iterable<EcouteurDEvenementsDeJeu> $ecouteurs */
    public function __construct(#[AutowireIterator('app.jeu.ecouteur')] private iterable $ecouteurs)
    {
    }

    public function annoncer(string $jeu, EvenementDeJeu $evenement): void
    {
        foreach ($this->ecouteurs as $ecouteur) {
            $ecouteur->surEvenement($jeu, $evenement);
        }
    }
}
