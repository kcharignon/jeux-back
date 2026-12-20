<?php

declare(strict_types=1);

namespace App\Salle\Application\Command\ChangerPseudoMembre;

use App\Salle\Domain\Interface\SalleRepository;
use App\Salle\Domain\Model\JoueurId;
use App\Salle\Domain\Model\Pseudo;
use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Sans salle (ou salle expiree), il n'y a rien a renommer : ce n'est pas une erreur. */
#[AsMessageHandler]
final readonly class ChangerPseudoMembreHandler
{
    public function __construct(private SalleRepository $salles, private Clock $horloge)
    {
    }

    public function __invoke(ChangerPseudoMembreCommand $commande): void
    {
        $joueur = JoueurId::depuis($commande->joueurId);
        $pseudo = Pseudo::depuis($commande->pseudo);

        $salle = $this->salles->trouverCourante($joueur);
        if (null === $salle || $salle->estExpiree($this->horloge->maintenant())) {
            return;
        }

        $salle->renommer($joueur, $pseudo);
        $this->salles->enregistrer($salle);
    }
}
