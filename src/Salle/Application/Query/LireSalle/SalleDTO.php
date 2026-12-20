<?php

declare(strict_types=1);

namespace App\Salle\Application\Query\LireSalle;

/** Schema `Salle` du contrat. `partie` : la partie en cours (null : aucune). Aucun identifiant de joueur, ni de salle : le code suffit. `seq` : dernier evenement du journal deja reflete par cet etat (ADR 0011). */
final readonly class SalleDTO
{
    /** @param list<JoueurDansSalleDTO> $joueurs dans l'ordre d'arrivee */
    public function __construct(public string $code, public int $capacite, public string $expireLe, public int $seq, public array $joueurs, public ?PartieEnCoursDTO $partie = null)
    {
    }

    public function demandeurEstMembre(): bool
    {
        foreach ($this->joueurs as $joueur) {
            if ($joueur->estMoi) {
                return true;
            }
        }

        return false;
    }
}
