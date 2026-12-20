<?php

declare(strict_types=1);

namespace App\Identite\Application\Query\LireMoi;

use App\Shared\Application\Bus\QueryInterface;

final readonly class LireMoiQuery implements QueryInterface
{
    public function __construct(public string $joueurId)
    {
    }
}
