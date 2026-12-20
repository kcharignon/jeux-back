<?php

declare(strict_types=1);

namespace App\Salle\Application\Port;

/**
 * Port vers le contexte `Jeu` : creer la partie que l'hote lance. Adapte dans `Infrastructure/Acl/` ; `Salle` n'importe
 * jamais `Jeu`. Le jeu refuse ce qu'il ne sait pas arbitrer (jeu inconnu, nombre de joueurs hors bornes) : l'erreur
 * remonte, et la transaction de la commande annule aussi le changement de la salle.
 */
interface LancementDePartie
{
    /** @param list<string> $membres identifiants publics de membre, dans l'ordre d'arrivee */
    public function lancer(string $partieId, string $jeu, array $membres): void;
}
