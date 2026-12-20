<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\ProlongerJoueur;

use App\Identite\Domain\Interface\JoueurRepository;
use App\Identite\Domain\Model\JoueurId;
use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ProlongerJoueurHandler
{
    public function __construct(private JoueurRepository $joueurs, private Clock $horloge)
    {
    }

    public function __invoke(ProlongerJoueurCommand $commande): void
    {
        $maintenant = $this->horloge->maintenant();
        $joueur = $this->joueurs->trouverActif(JoueurId::depuis($commande->id), $maintenant);
        if (null === $joueur) {
            return; // expire entre l'authentification et ici : rien a prolonger
        }

        if ($joueur->prolonger($maintenant)) {
            $this->joueurs->enregistrer($joueur);
        }
    }
}
