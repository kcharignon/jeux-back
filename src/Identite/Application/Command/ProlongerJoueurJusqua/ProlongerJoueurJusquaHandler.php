<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\ProlongerJoueurJusqua;

use App\Identite\Domain\Interface\JoueurRepository;
use App\Identite\Domain\Model\JoueurId;
use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ProlongerJoueurJusquaHandler
{
    public function __construct(private JoueurRepository $joueurs, private Clock $horloge)
    {
    }

    public function __invoke(ProlongerJoueurJusquaCommand $commande): void
    {
        $joueur = $this->joueurs->trouverActif(JoueurId::depuis($commande->id), $this->horloge->maintenant());
        if (null === $joueur) {
            return;
        }

        if ($joueur->prolongerJusqua($commande->instant)) {
            $this->joueurs->enregistrer($joueur);
        }
    }
}
