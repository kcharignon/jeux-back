<?php

declare(strict_types=1);

namespace App\Identite\Application\Query\AuthentifierJoueur;

use App\Shared\Application\Bus\QueryInterface;

/** Pose par l'authentificateur : « cet uuid est-il un joueur non expire ? ». */
final readonly class AuthentifierJoueurQuery implements QueryInterface
{
    public function __construct(public string $id)
    {
    }
}
