<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\CreerJoueur;

use App\Identite\Domain\Interface\JoueurRepository;
use App\Identite\Domain\Model\Joueur;
use App\Identite\Domain\Model\JoueurId;
use App\Identite\Domain\Model\Pseudo;
use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class CreerJoueurHandler
{
    public function __construct(private JoueurRepository $joueurs, private Clock $horloge)
    {
    }

    public function __invoke(CreerJoueurCommand $commande): void
    {
        $joueur = Joueur::creer(JoueurId::depuis($commande->id), Pseudo::depuis($commande->pseudo), $this->horloge->maintenant());

        $this->joueurs->enregistrer($joueur);
    }
}
