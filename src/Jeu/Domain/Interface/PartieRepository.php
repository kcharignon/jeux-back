<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Interface;

use App\Jeu\Domain\Model\Partie;
use App\Jeu\Domain\Model\PartieId;

/** Ecriture : charger une partie pour la modifier. Pour afficher, on passe par un Loader. */
interface PartieRepository
{
    /** Verrouille la partie jusqu'a la fin de la transaction : deux actions simultanees ne s'appliquent jamais ensemble. */
    public function trouver(PartieId $id): ?Partie;

    /** Ecrit l'etat, les actions et les evenements nouveaux ; leve si une autre ecriture est passee entre-temps. */
    public function enregistrer(Partie $partie): void;
}
