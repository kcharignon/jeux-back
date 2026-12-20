<?php

declare(strict_types=1);

namespace App\Salle\Application\Query\LireSalleCourante;

use App\Salle\Application\Loader\SalleLoader;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final readonly class LireSalleCouranteQueryHandler
{
    public function __construct(private SalleLoader $salles, private Clock $horloge)
    {
    }

    public function __invoke(LireSalleCouranteQuery $requete): ?SalleDTO
    {
        return $this->salles->lireCourante($requete->joueurId, $this->horloge->maintenant());
    }
}
