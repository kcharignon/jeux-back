<?php

declare(strict_types=1);

namespace App\Jeu\Application\Query\ListerPartiesEchues;

final readonly class PartiesEchuesDTO
{
    /** @param list<PartieEchueDTO> $parties */
    public function __construct(public array $parties)
    {
    }
}
