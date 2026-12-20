<?php

declare(strict_types=1);

namespace App\Jeu\Application\Command\CreerPartie;

use App\Jeu\Domain\Interface\CatalogueDesJeux;
use App\Jeu\Domain\Interface\PartieRepository;
use App\Jeu\Domain\Model\Partie;
use App\Jeu\Domain\Model\PartieId;
use App\Shared\Domain\Interface\Clock;
use App\Shared\Domain\Interface\RandomSource;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class CreerPartieHandler
{
    public function __construct(
        private CatalogueDesJeux $catalogue,
        private PartieRepository $parties,
        private RandomSource $alea,
        private Clock $horloge,
    ) {
    }

    public function __invoke(CreerPartieCommand $commande): void
    {
        $regles = $this->catalogue->trouver($commande->jeu);
        // La graine est tiree ici, une fois : c'est elle (et le journal) qui rend la partie rejouable.
        $graine = $this->alea->entierEntre(1, 2_147_483_647);

        $this->parties->enregistrer(
            Partie::creer(PartieId::depuis($commande->partieId), $regles, $commande->joueurs, $graine, $this->horloge->maintenant()),
        );
    }
}
