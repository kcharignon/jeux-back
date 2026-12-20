<?php

declare(strict_types=1);

namespace App\Salle\Application\Command\QuitterSalle;

use App\Salle\Application\Port\DepartDePartie;
use App\Salle\Domain\Interface\SalleRepository;
use App\Salle\Domain\Model\CodeSalle;
use App\Salle\Domain\Model\JoueurId;
use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Sans reproche : un code mal forme, une salle disparue ou un joueur qui n'y est pas ne sont pas des erreurs (toujours `204`).
 * Si la salle jouait, le jeu apprend le depart APRES l'ecriture de la salle : il peut terminer la partie, ce qui reecrit la salle.
 */
#[AsMessageHandler]
final readonly class QuitterSalleHandler
{
    public function __construct(private SalleRepository $salles, private DepartDePartie $departs, private Clock $horloge)
    {
    }

    public function __invoke(QuitterSalleCommand $commande): void
    {
        $code = CodeSalle::essayer($commande->code);
        $salle = null === $code ? null : $this->salles->trouverParCode($code, $this->horloge->maintenant());
        $joueur = JoueurId::depuis($commande->joueurId);
        if (null === $salle || !$salle->aMembre($joueur)) {
            return;
        }

        $partieId = $salle->partie()?->id;
        $membreId = $salle->idDuMembre($joueur)?->valeur();

        $salle->quitter($joueur);
        if ($salle->estVide()) {
            $this->salles->supprimer($salle);
        } else {
            $this->salles->enregistrer($salle);
        }

        if (null !== $partieId && null !== $membreId) {
            $this->departs->partir($partieId, $membreId);
        }
    }
}
