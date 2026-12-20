<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\CreerJoueur;

use App\Shared\Application\Bus\CommandInterface;

/** Cree un joueur. L'identifiant est tire par le controller (il le relit ensuite) ; le pseudo est valide par le domaine. */
final readonly class CreerJoueurCommand implements CommandInterface
{
    public function __construct(public string $id, public ?string $pseudo)
    {
    }
}
