<?php

declare(strict_types=1);

namespace App\Salle\Application\Query\LireEvenementsSalle;

/**
 * La suite du journal pour un client. `seq` est le dernier evenement de la salle. Si `instantaneRequis`, le client est trop
 * en retard (evenements purges) ou en avance (salle refaite) : il relit la salle entiere (`lireSalle`, qui porte son `seq`)
 * et repart de la ; `evenements` est alors vide.
 */
final readonly class EvenementsSalleDTO
{
    /** @param list<EvenementSalleDTO> $evenements dans l'ordre, sans trou, a partir de `depuisSeq + 1` */
    public function __construct(public int $seq, public bool $instantaneRequis, public array $evenements)
    {
    }
}
