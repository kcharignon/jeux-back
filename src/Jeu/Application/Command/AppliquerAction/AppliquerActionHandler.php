<?php

declare(strict_types=1);

namespace App\Jeu\Application\Command\AppliquerAction;

use App\Jeu\Application\Service\ApplicateurDAction;
use App\Jeu\Domain\Model\Action;
use App\Jeu\Domain\Model\PartieId;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Une action = une transaction : la partie est verrouillee, l'action appliquee, l'etat et le journal ecrits ensemble. */
#[AsMessageHandler]
final readonly class AppliquerActionHandler
{
    public function __construct(private ApplicateurDAction $applicateur)
    {
    }

    public function __invoke(AppliquerActionCommand $commande): void
    {
        $this->applicateur->appliquer(
            PartieId::depuis($commande->partieId),
            new Action($commande->actionId, $commande->type, $commande->joueur, $commande->donnees),
        );
    }
}
