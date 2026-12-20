<?php

declare(strict_types=1);

namespace App\Identite\Application\Query\LireMoi;

/** La salle ou se trouve le joueur, meme forme que `lireSalle` du contrat (copie propre a `Identite`, aucun import de `Salle`). */
final readonly class SalleCouranteDTO
{
    /** @param list<JoueurDansSalleDTO> $joueurs */
    public function __construct(public string $code, public int $capacite, public string $expireLe, public int $seq, public array $joueurs, public ?PartieEnCoursDTO $partie = null)
    {
    }
}
