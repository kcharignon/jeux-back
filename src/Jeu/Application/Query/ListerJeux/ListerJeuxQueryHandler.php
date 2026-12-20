<?php

declare(strict_types=1);

namespace App\Jeu\Application\Query\ListerJeux;

use App\Jeu\Application\Loader\CatalogueLoader;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final readonly class ListerJeuxQueryHandler
{
    public function __construct(private CatalogueLoader $catalogue)
    {
    }

    public function __invoke(ListerJeuxQuery $requete): JeuxDTO
    {
        $jeux = $this->catalogue->lister();

        return new JeuxDTO($jeux, count($jeux));
    }
}
