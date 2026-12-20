<?php

declare(strict_types=1);

namespace App\Identite\Application\Port;

/**
 * Port vers le contexte `Salle` : le pseudo qu'un joueur porte dans sa salle suit celui de son identite. Adapte dans
 * `Infrastructure/Acl/` ; `Identite` n'importe jamais `Salle`.
 */
interface PseudoDansSalle
{
    /**
     * Renomme le joueur dans sa salle courante, s'il en a une (sinon ne fait rien).
     *
     * @throws \App\Shared\Domain\Exception\ExceptionMetier `PSEUDO_DEJA_PRIS` quand un autre membre a deja ce pseudo
     */
    public function renommerMembre(string $joueurId, string $pseudo): void;
}
