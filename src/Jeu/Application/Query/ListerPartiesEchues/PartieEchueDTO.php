<?php

declare(strict_types=1);

namespace App\Jeu\Application\Query\ListerPartiesEchues;

/** `seq` : le numero de la partie quand on l'a lue ; il sert de cle d'idempotence au `temps_ecoule` de cette echeance. */
final readonly class PartieEchueDTO
{
    public function __construct(public string $partieId, public int $seq)
    {
    }
}
