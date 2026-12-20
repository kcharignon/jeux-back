<?php

declare(strict_types=1);

namespace App\Identite\Application\Query\LireMoi;

use App\Identite\Application\Loader\JoueurLoader;
use App\Identite\Application\Loader\SalleCouranteLoader;
use App\Identite\Domain\Exception\JoueurException;
use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final readonly class LireMoiQueryHandler
{
    public function __construct(
        private JoueurLoader $joueurs,
        private SalleCouranteLoader $salles,
        private Clock $horloge,
    ) {
    }

    public function __invoke(LireMoiQuery $requete): MoiDTO
    {
        $joueur = $this->joueurs->lireActif($requete->joueurId, $this->horloge->maintenant()) ?? throw JoueurException::inconnu();

        return new MoiDTO($joueur->pseudo, $this->salles->lire($requete->joueurId));
    }
}
