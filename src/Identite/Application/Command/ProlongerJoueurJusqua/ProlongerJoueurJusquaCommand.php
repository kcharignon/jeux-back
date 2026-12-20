<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\ProlongerJoueurJusqua;

use App\Shared\Application\Bus\CommandInterface;

/**
 * Publiee pour le contexte `Salle` (adaptateur `Infrastructure/Acl/` de `Salle`, JB-006) : un joueur membre d'une salle
 * non expiree n'expire jamais avant elle.
 */
final readonly class ProlongerJoueurJusquaCommand implements CommandInterface
{
    public function __construct(public string $id, public \DateTimeImmutable $instant)
    {
    }
}
