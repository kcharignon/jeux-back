<?php

declare(strict_types=1);

namespace App\Identite\Application\Query\AuthentifierJoueur;

use App\Identite\Application\Loader\JoueurLoader;
use App\Identite\Domain\Service\DureeDeVieJoueur;
use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final readonly class AuthentifierJoueurQueryHandler
{
    public function __construct(private JoueurLoader $joueurs, private Clock $horloge)
    {
    }

    /** Null : inconnu ou expire (le meme resultat, l'appelant ne doit pas pouvoir les distinguer). */
    public function __invoke(AuthentifierJoueurQuery $requete): ?JoueurAuthentifieDTO
    {
        $maintenant = $this->horloge->maintenant();
        $joueur = $this->joueurs->lireActif($requete->id, $maintenant);
        if (null === $joueur) {
            return null;
        }

        return new JoueurAuthentifieDTO($joueur->id, $joueur->pseudo, DureeDeVieJoueur::doitEtreProlonge($joueur->expireLe, $maintenant));
    }
}
