<?php

declare(strict_types=1);

namespace App\Jeu\Application\Command\QuitterPartie;

use App\Jeu\Application\Service\ApplicateurDAction;
use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Domain\Model\Action;
use App\Jeu\Domain\Model\PartieId;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Sans reproche, comme quitter une salle : une partie finie ou disparue, ou un membre qui ne jouait pas (il est arrive
 * apres le lancement : spectateur) ne sont pas des erreurs. Le depart est une action systeme, rejouable sans effet.
 */
#[AsMessageHandler]
final readonly class QuitterPartieHandler
{
    public function __construct(private ApplicateurDAction $applicateur)
    {
    }

    public function __invoke(QuitterPartieCommand $commande): void
    {
        try {
            $this->applicateur->appliquer(
                PartieId::depuis($commande->partieId),
                Action::systeme('parti-'.$commande->membreId, 'joueur_parti', ['joueur' => $commande->membreId]),
            );
        } catch (PartieException) {
            // Rien a faire : la partie ne comptait pas sur lui, ou n'existe plus.
        }
    }
}
