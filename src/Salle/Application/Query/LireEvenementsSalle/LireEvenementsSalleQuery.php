<?php

declare(strict_types=1);

namespace App\Salle\Application\Query\LireEvenementsSalle;

use App\Shared\Application\Bus\QueryInterface;

/**
 * Pour le serveur temps reel SEUL (JB-007) : les evenements de la salle arrives apres `depuisSeq`. AUCUN controle d'acces ici : l'appelant
 * a deja verifie, au `room.join` (`LireSalleQuery`), que le joueur est membre ; ne jamais l'exposer a une route HTTP.
 */
final readonly class LireEvenementsSalleQuery implements QueryInterface
{
    public function __construct(public string $code, public int $depuisSeq)
    {
    }
}
