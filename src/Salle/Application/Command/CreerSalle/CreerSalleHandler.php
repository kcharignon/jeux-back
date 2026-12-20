<?php

declare(strict_types=1);

namespace App\Salle\Application\Command\CreerSalle;

use App\Salle\Application\Port\ProlongationJoueur;
use App\Salle\Domain\Interface\SalleRepository;
use App\Salle\Domain\Model\CodeSalle;
use App\Salle\Domain\Model\JoueurId;
use App\Salle\Domain\Model\MembreId;
use App\Salle\Domain\Model\Pseudo;
use App\Salle\Domain\Model\Salle;
use App\Salle\Domain\Model\SalleId;
use App\Salle\Domain\Service\QuitterLaSalleCourante;
use App\Shared\Domain\Interface\Clock;
use App\Shared\Domain\Interface\RandomSource;
use App\Shared\Domain\Interface\UuidGenerator;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class CreerSalleHandler
{
    /** Un tirage sur 887 millions : plus d'un echec de suite est deja invraisemblable. */
    private const ESSAIS_DE_CODE = 10;

    public function __construct(
        private SalleRepository $salles,
        private QuitterLaSalleCourante $depart,
        private ProlongationJoueur $prolongation,
        private Clock $horloge,
        private UuidGenerator $uuid,
        private RandomSource $alea,
    ) {
    }

    public function __invoke(CreerSalleCommand $commande): void
    {
        $joueur = JoueurId::depuis($commande->joueurId);
        $pseudo = Pseudo::depuis($commande->pseudo);
        $maintenant = $this->horloge->maintenant();

        $salle = Salle::creer(SalleId::depuis($this->uuid->generer()), $this->codeLibre(), $joueur, MembreId::tirer($this->alea), $pseudo, $maintenant);

        $this->depart->quitter($joueur);
        $this->salles->enregistrer($salle);
        $this->prolongation->prolongerJusqua($joueur->valeur(), $salle->expireLe());
    }

    private function codeLibre(): CodeSalle
    {
        for ($essai = 0; $essai < self::ESSAIS_DE_CODE; ++$essai) {
            $code = CodeSalle::tirer($this->alea);
            if ($this->salles->codeDisponible($code)) {
                return $code;
            }
        }

        throw new \RuntimeException('Aucun code de salle libre apres plusieurs tirages.');
    }
}
