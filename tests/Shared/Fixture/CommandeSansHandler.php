<?php

declare(strict_types=1);

namespace App\Tests\Shared\Fixture;

use App\Shared\Application\Bus\CommandInterface;

final readonly class CommandeSansHandler implements CommandInterface
{
}
