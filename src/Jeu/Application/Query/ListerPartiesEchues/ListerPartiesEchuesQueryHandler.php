<?php

declare(strict_types=1);

namespace App\Jeu\Application\Query\ListerPartiesEchues;

use App\Jeu\Application\Loader\PartieLoader;
use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final readonly class ListerPartiesEchuesQueryHandler
{
    public function __construct(private PartieLoader $parties, private Clock $horloge)
    {
    }

    public function __invoke(ListerPartiesEchuesQuery $requete): PartiesEchuesDTO
    {
        return new PartiesEchuesDTO($this->parties->echues($this->horloge->maintenant(), $requete->limite));
    }
}
