<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Model;

/** Le resultat d'une application des regles : le nouvel etat (JSON-compatible, il est garde tel quel) et les evenements produits, dans l'ordre. */
final readonly class Transition
{
    /**
     * @param array<string, mixed>  $etat
     * @param list<EvenementDeJeu> $evenements
     */
    public function __construct(public array $etat, public array $evenements = [])
    {
    }
}
