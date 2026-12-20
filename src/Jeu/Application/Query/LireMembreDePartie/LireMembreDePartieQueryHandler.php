<?php

declare(strict_types=1);

namespace App\Jeu\Application\Query\LireMembreDePartie;

use App\Jeu\Application\Loader\MembreDePartieLoader;
use App\Jeu\Domain\Exception\PartieException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final readonly class LireMembreDePartieQueryHandler
{
    public function __construct(private MembreDePartieLoader $membres)
    {
    }

    /** @throws PartieException `PARTIE_INTROUVABLE` : la partie n'existe pas, ou ce joueur n'est pas dans la salle qui la joue (on ne dit pas laquelle) */
    public function __invoke(LireMembreDePartieQuery $requete): MembreDePartieDTO
    {
        $membre = $this->membres->lire($requete->partieId, $requete->joueurId) ?? throw PartieException::introuvable();

        return new MembreDePartieDTO($membre);
    }
}
