<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Uuid;

use App\Shared\Domain\Interface\UuidGenerator;
use Symfony\Component\Uid\Uuid;

/** Uuid v7 (ordonne dans le temps, 74 bits d'alea) tire par le serveur. */
final readonly class SymfonyUuidGenerator implements UuidGenerator
{
    public function generer(): string
    {
        return Uuid::v7()->toRfc4122();
    }
}
