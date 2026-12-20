<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Clock;

use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Clock\ClockInterface;

/** L'heure reelle, en UTC (via le composant Clock de Symfony, qu'un test d'integration peut figer). */
final readonly class SystemClock implements Clock
{
    public function __construct(private ClockInterface $horloge)
    {
    }

    public function maintenant(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->horloge->withTimeZone('UTC')->now());
    }
}
