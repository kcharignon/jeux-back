<?php

declare(strict_types=1);

namespace App\Identite\Application\Query\LireJoueurCree;

use App\Shared\Application\Bus\QueryInterface;

final readonly class LireJoueurCreeQuery implements QueryInterface
{
    public function __construct(public string $id)
    {
    }
}
