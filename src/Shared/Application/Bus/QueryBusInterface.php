<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

/**
 * Bus des lectures. Une requete ne modifie jamais l'etat. Un seul handler par requete, qui rend un DTO.
 */
interface QueryBusInterface
{
    public function ask(QueryInterface $requete): mixed;
}
