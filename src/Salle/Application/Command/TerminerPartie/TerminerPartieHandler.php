<?php

declare(strict_types=1);

namespace App\Salle\Application\Command\TerminerPartie;

use App\Salle\Domain\Interface\SalleRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Sans reproche : une salle disparue (tout le monde est parti) ou deja libre n'est pas une erreur. */
#[AsMessageHandler]
final readonly class TerminerPartieHandler
{
    public function __construct(private SalleRepository $salles)
    {
    }

    public function __invoke(TerminerPartieCommand $commande): void
    {
        $salle = $this->salles->trouverParPartie($commande->partieId);
        if (null !== $salle && $salle->terminerPartie($commande->partieId)) {
            $this->salles->enregistrer($salle);
        }
    }
}
