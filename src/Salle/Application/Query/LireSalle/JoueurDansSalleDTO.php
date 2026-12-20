<?php

declare(strict_types=1);

namespace App\Salle\Application\Query\LireSalle;

/** Un membre vu par un autre : son identifiant public (ADR 0011), son pseudo, et rien qui l'identifie vraiment (`estMoi` ne vaut vrai que pour le demandeur). */
final readonly class JoueurDansSalleDTO
{
    public function __construct(public string $id, public string $pseudo, public bool $estHote, public bool $estMoi)
    {
    }
}
