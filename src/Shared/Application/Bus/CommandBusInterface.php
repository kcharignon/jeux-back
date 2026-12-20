<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

/**
 * Bus des ecritures. Chaque commande est ATOMIQUE : si son handler echoue, rien n'est ecrit.
 * Un seul handler par commande. Les exceptions du handler remontent telles quelles (pas d'enveloppe du bus).
 */
interface CommandBusInterface
{
    /** Rend ce que le handler rend (souvent rien : `null`). */
    public function dispatch(CommandInterface $commande): mixed;
}
