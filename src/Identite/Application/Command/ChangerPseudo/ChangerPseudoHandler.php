<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\ChangerPseudo;

use App\Identite\Application\Port\PseudoDansSalle;
use App\Identite\Domain\Exception\JoueurException;
use App\Identite\Domain\Interface\JoueurRepository;
use App\Identite\Domain\Model\JoueurId;
use App\Identite\Domain\Model\Pseudo;
use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Le pseudo d'un joueur change en un seul geste, dans son identite ET dans sa salle courante : tout ou rien (une seule
 * transaction du bus). Si un autre membre porte deja ce pseudo (`PSEUDO_DEJA_PRIS`), rien ne change nulle part.
 */
#[AsMessageHandler]
final readonly class ChangerPseudoHandler
{
    public function __construct(private JoueurRepository $joueurs, private PseudoDansSalle $salle, private Clock $horloge)
    {
    }

    public function __invoke(ChangerPseudoCommand $commande): void
    {
        $id = JoueurId::depuis($commande->joueurId);
        $pseudo = Pseudo::depuis($commande->pseudo);

        // La salle d'abord : meme ordre de verrous que les commandes de `Salle` (la salle, puis le joueur).
        $this->salle->renommerMembre($id->valeur(), $pseudo->valeur());

        $joueur = $this->joueurs->trouverActif($id, $this->horloge->maintenant()) ?? throw JoueurException::inconnu();
        if ($joueur->renommer($pseudo)) {
            $this->joueurs->enregistrer($joueur);
        }
    }
}
