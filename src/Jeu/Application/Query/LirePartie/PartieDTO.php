<?php

declare(strict_types=1);

namespace App\Jeu\Application\Query\LirePartie;

/** La partie pour un membre : sa vue privee (null si non demandee) et les evenements qu'il peut voir, jusqu'a `seq`. */
final readonly class PartieDTO
{
    /**
     * @param array<string, mixed>|null $vue
     * @param list<EvenementPartieDTO>  $evenements
     */
    public function __construct(
        public string $id,
        public string $jeu,
        public int $seq,
        public bool $terminee,
        public ?array $vue,
        public array $evenements,
    ) {
    }
}
