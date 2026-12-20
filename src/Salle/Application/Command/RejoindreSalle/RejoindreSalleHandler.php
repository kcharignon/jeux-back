<?php

declare(strict_types=1);

namespace App\Salle\Application\Command\RejoindreSalle;

use App\Salle\Application\Port\ProlongationJoueur;
use App\Salle\Domain\Exception\SalleException;
use App\Salle\Domain\Interface\SalleRepository;
use App\Salle\Domain\Model\CodeSalle;
use App\Salle\Domain\Model\JoueurId;
use App\Salle\Domain\Model\MembreId;
use App\Salle\Domain\Model\Pseudo;
use App\Salle\Domain\Service\QuitterLaSalleCourante;
use App\Shared\Domain\Interface\Clock;
use App\Shared\Domain\Interface\RandomSource;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RejoindreSalleHandler
{
    public function __construct(
        private SalleRepository $salles,
        private QuitterLaSalleCourante $depart,
        private ProlongationJoueur $prolongation,
        private Clock $horloge,
        private RandomSource $alea,
    ) {
    }

    public function __invoke(RejoindreSalleCommand $commande): void
    {
        $joueur = JoueurId::depuis($commande->joueurId);
        $maintenant = $this->horloge->maintenant();

        $code = CodeSalle::essayer($commande->code);
        $salle = (null === $code ? null : $this->salles->trouverParCode($code, $maintenant)) ?? throw SalleException::introuvable();

        // Retour apres une coupure ou un rafraichissement : rien ne change, le pseudo d'origine est garde (et celui du corps ignore).
        if ($salle->aMembre($joueur)) {
            return;
        }

        // Le domaine refuse (salle pleine, pseudo pris) AVANT que le joueur ne quitte son ancienne salle : rien ne bouge.
        $salle->rejoindre($joueur, Pseudo::depuis($commande->pseudo), MembreId::tirer($this->alea), $maintenant);

        $this->depart->quitter($joueur);
        $this->salles->enregistrer($salle);
        $this->prolongation->prolongerJusqua($joueur->valeur(), $salle->expireLe());
    }
}
