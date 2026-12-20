<?php

declare(strict_types=1);

namespace App\Jeu\Application\Command\AppliquerAction;

use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Domain\Interface\CatalogueDesJeux;
use App\Jeu\Domain\Interface\PartieRepository;
use App\Jeu\Domain\Model\Action;
use App\Jeu\Domain\Model\PartieId;
use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Une action = une transaction : la partie est verrouillee, l'action appliquee, l'etat et le journal ecrits ensemble. */
#[AsMessageHandler]
final readonly class AppliquerActionHandler
{
    public function __construct(
        private CatalogueDesJeux $catalogue,
        private PartieRepository $parties,
        private Clock $horloge,
    ) {
    }

    public function __invoke(AppliquerActionCommand $commande): void
    {
        $partie = $this->parties->trouver(PartieId::depuis($commande->partieId)) ?? throw PartieException::introuvable();
        $regles = $this->catalogue->trouver($partie->jeu());

        $partie->appliquer(
            $regles,
            new Action($commande->actionId, $commande->type, $commande->joueur, $commande->donnees),
            $this->horloge->maintenant(),
        );
        $this->parties->enregistrer($partie);
    }
}
