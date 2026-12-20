<?php

declare(strict_types=1);

namespace App\Salle\Application\Query\LireEvenementsSalle;

/** Lecture brute du journal par le Loader : le handler decide du trou et de l'acces. */
final readonly class JournalSalleDTO
{
    /** @param list<EvenementSalleDTO> $evenements ceux de `seq > depuisSeq` encore gardes, dans l'ordre (vide si le demandeur n'est pas membre) */
    public function __construct(public int $seq, public bool $demandeurEstMembre, public array $evenements)
    {
    }
}
