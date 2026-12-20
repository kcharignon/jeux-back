<?php

declare(strict_types=1);

namespace App\Salle\Application\Query\LireSalle;

use App\Shared\Application\Bus\QueryInterface;

final readonly class LireSalleQuery implements QueryInterface
{
    public function __construct(public string $code, public string $joueurId)
    {
    }
}
