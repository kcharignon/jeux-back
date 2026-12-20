<?php

declare(strict_types=1);

namespace App\Salle\Application\Command\QuitterSalle;

use App\Shared\Application\Bus\CommandInterface;

final readonly class QuitterSalleCommand implements CommandInterface
{
    public function __construct(public string $code, public string $joueurId)
    {
    }
}
