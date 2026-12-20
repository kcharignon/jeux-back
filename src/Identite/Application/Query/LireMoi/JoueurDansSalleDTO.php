<?php

declare(strict_types=1);

namespace App\Identite\Application\Query\LireMoi;

final readonly class JoueurDansSalleDTO
{
    public function __construct(public string $id, public string $pseudo, public bool $estHote, public bool $estMoi)
    {
    }
}
