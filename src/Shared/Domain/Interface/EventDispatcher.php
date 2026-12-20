<?php

declare(strict_types=1);

namespace App\Shared\Domain\Interface;

/**
 * Publie un evenement de domaine (ADR 0002 point 7) : un effet sans retour (diffusion aux joueurs, statistiques).
 * Le consommateur reagit par une commande a lui ; l'emetteur n'attend rien.
 */
interface EventDispatcher
{
    public function dispatch(object $evenement): void;
}
