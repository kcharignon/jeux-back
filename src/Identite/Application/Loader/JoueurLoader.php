<?php

declare(strict_types=1);

namespace App\Identite\Application\Loader;

interface JoueurLoader
{
    /** Le joueur s'il existe et n'a pas expire a cet instant, sinon null. */
    public function lireActif(string $id, \DateTimeImmutable $maintenant): ?JoueurActifDTO;
}
