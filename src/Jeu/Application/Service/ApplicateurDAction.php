<?php

declare(strict_types=1);

namespace App\Jeu\Application\Service;

use App\Jeu\Application\Port\EcouteursDeJeu;
use App\Jeu\Application\Port\FinDePartie;
use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Domain\Interface\CatalogueDesJeux;
use App\Jeu\Domain\Interface\PartieRepository;
use App\Jeu\Domain\Model\Action;
use App\Jeu\Domain\Model\PartieId;
use App\Shared\Domain\Interface\Clock;

/**
 * Appliquer une action a une partie, dans la transaction de la commande qui l'appelle : charger sous verrou, appliquer, prevenir
 * les ecouteurs des evenements nouveaux, ecrire, puis dire a la salle si la partie vient de finir. Partage par l'action d'un
 * joueur, le temps ecoule et le depart d'un joueur : un seul chemin, donc les memes effets.
 */
final readonly class ApplicateurDAction
{
    public function __construct(
        private CatalogueDesJeux $catalogue,
        private PartieRepository $parties,
        private Clock $horloge,
        private FinDePartie $fin,
        private EcouteursDeJeu $ecouteurs,
    ) {
    }

    /** @throws PartieException `PARTIE_INTROUVABLE`, `PARTIE_TERMINEE`, `ACTION_ILLEGALE` (rien n'est ecrit) */
    public function appliquer(PartieId $id, Action $action): void
    {
        $partie = $this->parties->trouver($id) ?? throw PartieException::introuvable();
        $etaitTerminee = $partie->estTerminee();

        $partie->appliquer($this->catalogue->trouver($partie->jeu()), $action, $this->horloge->maintenant());

        foreach ($partie->evenementsEnAttente() as $element) {
            $this->ecouteurs->annoncer($partie->jeu(), $element['evenement']);
        }
        $this->parties->enregistrer($partie);

        if (!$etaitTerminee && $partie->estTerminee()) {
            $this->fin->terminer($id->valeur());
        }
    }
}
