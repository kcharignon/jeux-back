<?php

declare(strict_types=1);

namespace App\Salle\Application\Query\LireSalle;

use App\Salle\Application\Loader\SalleLoader;
use App\Salle\Domain\Exception\SalleException;
use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final readonly class LireSalleQueryHandler
{
    public function __construct(private SalleLoader $salles, private Clock $horloge)
    {
    }

    public function __invoke(LireSalleQuery $requete): SalleDTO
    {
        // Le code est passe tel quel : le Loader le normalise, et un code mal forme n'est pas trouve, comme un code inconnu.
        $salle = $this->salles->lireParCode($requete->code, $requete->joueurId, $this->horloge->maintenant()) ?? throw SalleException::introuvable();

        return $salle->demandeurEstMembre() ? $salle : throw SalleException::pasDansLaSalle();
    }
}
