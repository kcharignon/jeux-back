<?php

declare(strict_types=1);

namespace App\Tests\Helper\Clock;

use App\Shared\Domain\Interface\Clock;

/** Horloge figee : le temps ne passe que si le test le demande (`avancerDe('5 hours')`). */
final class FrozenClock implements Clock
{
    private \DateTimeImmutable $instant;

    public function __construct(string $instant = '2026-12-20T12:00:00+00:00')
    {
        $this->instant = new \DateTimeImmutable($instant, new \DateTimeZone('UTC'));
    }

    public function maintenant(): \DateTimeImmutable
    {
        return $this->instant;
    }

    /** @param string $duree par exemple `30 minutes`, `8 hours` */
    public function avancerDe(string $duree): void
    {
        $this->instant = $this->instant->modify('+'.$duree);
    }
}
