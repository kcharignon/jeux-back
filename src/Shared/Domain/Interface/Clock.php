<?php

declare(strict_types=1);

namespace App\Shared\Domain\Interface;

/**
 * Source de l'heure. Le domaine ne lit jamais l'heure du systeme (ADR 0002 point 5) : il recoit un `Clock`,
 * ce qui rend une expiration ou une prolongation testable sans attendre.
 */
interface Clock
{
    /** L'instant present, toujours en UTC. */
    public function maintenant(): \DateTimeImmutable;
}
