<?php

declare(strict_types=1);

namespace App\Identite\Application\Query\AuthentifierJoueur;

final readonly class JoueurAuthentifieDTO
{
    public function __construct(public string $id, public string $pseudo, public bool $aProlonger)
    {
    }
}
