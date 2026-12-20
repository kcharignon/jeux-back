<?php

declare(strict_types=1);

namespace App\Salle\Application\Loader;

use App\Salle\Application\Query\LireEvenementsSalle\JournalSalleDTO;

/** Port de lecture du journal d'evenements de salle (ADR 0011). */
interface JournalSalleLoader
{
    /**
     * Null si la salle n'existe pas ou a expire (le code est mis en majuscules ; mal forme = inconnu). Les evenements de
     * `seq > depuisSeq` encore gardes (500 au plus), dans l'ordre, seulement pour un membre de la salle.
     */
    public function lire(string $code, string $joueurId, int $depuisSeq, \DateTimeImmutable $maintenant): ?JournalSalleDTO;
}
