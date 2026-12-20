<?php

declare(strict_types=1);

namespace App\Salle\Application\Command\LancerPartie;

use App\Salle\Application\Port\LancementDePartie;
use App\Salle\Domain\Exception\SalleException;
use App\Salle\Domain\Interface\SalleRepository;
use App\Salle\Domain\Model\CodeSalle;
use App\Salle\Domain\Model\JoueurId;
use App\Shared\Domain\Interface\Clock;
use App\Shared\Domain\Interface\UuidGenerator;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * L'hote lance une partie. Le domaine de la salle refuse d'abord (pas membre, pas hote, partie deja en cours) ; puis le jeu
 * cree la partie et refuse ce qu'il ne sait pas arbitrer ; la salle n'est ecrite qu'ensuite, dans la meme transaction.
 */
#[AsMessageHandler]
final readonly class LancerPartieHandler
{
    public function __construct(
        private SalleRepository $salles,
        private LancementDePartie $parties,
        private UuidGenerator $identifiants,
        private Clock $horloge,
    ) {
    }

    public function __invoke(LancerPartieCommand $commande): void
    {
        $code = CodeSalle::essayer($commande->code);
        $salle = (null === $code ? null : $this->salles->trouverParCode($code, $this->horloge->maintenant())) ?? throw SalleException::introuvable();

        $partieId = $this->identifiants->generer();
        $membres = $salle->lancerPartie(JoueurId::depuis($commande->joueurId), $commande->jeu, $partieId);

        $this->parties->lancer($partieId, $commande->jeu, $membres);
        $this->salles->enregistrer($salle);
    }
}
