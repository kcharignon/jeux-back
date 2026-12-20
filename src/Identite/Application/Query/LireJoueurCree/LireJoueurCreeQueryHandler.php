<?php

declare(strict_types=1);

namespace App\Identite\Application\Query\LireJoueurCree;

use App\Identite\Application\Loader\JoueurLoader;
use App\Identite\Domain\Exception\JoueurException;
use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final readonly class LireJoueurCreeQueryHandler
{
    public function __construct(private JoueurLoader $joueurs, private Clock $horloge)
    {
    }

    public function __invoke(LireJoueurCreeQuery $requete): JoueurCreeDTO
    {
        $joueur = $this->joueurs->lireActif($requete->id, $this->horloge->maintenant()) ?? throw JoueurException::inconnu();

        return new JoueurCreeDTO($joueur->id, $joueur->pseudo, $joueur->expireLe->format(\DATE_ATOM));
    }
}
