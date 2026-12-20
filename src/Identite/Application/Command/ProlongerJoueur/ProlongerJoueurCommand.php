<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\ProlongerJoueur;

use App\Shared\Application\Bus\CommandInterface;

/** Repousse la vie d'un joueur actif de 8 h s'il lui reste moins de 4 h (envoyee par l'authentification). */
final readonly class ProlongerJoueurCommand implements CommandInterface
{
    public function __construct(public string $id)
    {
    }
}
