<?php

declare(strict_types=1);

namespace App\Jeu\Application\Loader;

use App\Jeu\Application\Query\LirePartie\EvenementPartieDTO;
use App\Jeu\Application\Query\LirePartie\PartieBruteDTO;
use App\Jeu\Application\Query\ListerPartiesEchues\PartieEchueDTO;

/** Lecture des parties, pour afficher et diffuser (jamais pour modifier : c'est le repository). */
interface PartieLoader
{
    public function lire(string $partieId): ?PartieBruteDTO;

    /**
     * Les evenements que ce membre a le droit de voir (publics, ou qui lui sont adresses) numerotes de `$apres` (exclu) a `$jusqua` (inclus).
     *
     * @return list<EvenementPartieDTO>
     */
    public function evenementsVisibles(string $partieId, string $membreId, int $apres, int $jusqua): array;

    /**
     * Les parties en cours dont l'echeance est passee, la plus ancienne d'abord.
     *
     * @return list<PartieEchueDTO>
     */
    public function echues(\DateTimeImmutable $maintenant, int $limite): array;
}
