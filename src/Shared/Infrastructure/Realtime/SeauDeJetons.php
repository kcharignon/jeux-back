<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Realtime;

/** Plafond de debit d'une connexion (20 messages par seconde, rafale de 40) : un jeton par message, recharge continue. */
final class SeauDeJetons
{
    private float $jetons;
    private float $dernierInstant;

    /** @param \Closure(): float $maintenant le temps en secondes (monotone) */
    public function __construct(private readonly int $capacite, private readonly float $parSeconde, private readonly \Closure $maintenant)
    {
        $this->jetons = (float) $capacite;
        $this->dernierInstant = ($this->maintenant)();
    }

    public function essayer(): bool
    {
        $instant = ($this->maintenant)();
        $this->jetons = min((float) $this->capacite, $this->jetons + ($instant - $this->dernierInstant) * $this->parSeconde);
        $this->dernierInstant = $instant;
        if ($this->jetons < 1.0) {
            return false;
        }
        --$this->jetons;

        return true;
    }
}
