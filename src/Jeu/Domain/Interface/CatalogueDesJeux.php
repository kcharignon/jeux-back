<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Interface;

use App\Jeu\Domain\Exception\PartieException;

/** Les jeux que ce serveur sait arbitrer. Un jeu s'ajoute en declarant ses regles : rien d'autre ne change. */
interface CatalogueDesJeux
{
    /** @throws PartieException `JEU_INCONNU` */
    public function trouver(string $identifiant): ReglesDuJeu;

    /** @return list<ReglesDuJeu> dans l'ordre du catalogue */
    public function tous(): array;
}
