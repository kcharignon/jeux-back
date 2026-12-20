<?php

declare(strict_types=1);

namespace App\Tests\Shared\Fixture;

use App\Shared\Application\Bus\QueryInterface;

final readonly class RequeteEssai implements QueryInterface
{
    public function __construct(public string $mode)
    {
    }
}
