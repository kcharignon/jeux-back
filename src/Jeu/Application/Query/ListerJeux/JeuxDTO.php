<?php

declare(strict_types=1);

namespace App\Jeu\Application\Query\ListerJeux;

/** Liste du contrat : `{member, totalItems}`. */
final readonly class JeuxDTO
{
    /** @param list<JeuDTO> $member */
    public function __construct(public array $member, public int $totalItems)
    {
    }
}
