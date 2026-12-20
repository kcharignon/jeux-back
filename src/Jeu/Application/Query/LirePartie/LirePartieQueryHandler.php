<?php

declare(strict_types=1);

namespace App\Jeu\Application\Query\LirePartie;

use App\Jeu\Application\Loader\PartieLoader;
use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Domain\Interface\CatalogueDesJeux;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final readonly class LirePartieQueryHandler
{
    public function __construct(private PartieLoader $parties, private CatalogueDesJeux $catalogue)
    {
    }

    /** @throws PartieException `PARTIE_INTROUVABLE` */
    public function __invoke(LirePartieQuery $requete): PartieDTO
    {
        $partie = $this->parties->lire($requete->partieId) ?? throw PartieException::introuvable();

        // La vue est calculee par les regles du jeu, pour CE membre : jamais l'etat brut. Les evenements s'arretent au numero lu.
        $vue = $requete->avecVue ? $this->catalogue->trouver($partie->jeu)->vuePour($partie->etat, $requete->membreId) : null;
        $evenements = null === $requete->depuisSeq ? [] : $this->parties->evenementsVisibles($partie->id, $requete->membreId, $requete->depuisSeq, $partie->seq);

        return new PartieDTO($partie->id, $partie->jeu, $partie->seq, $partie->terminee, $vue, $evenements);
    }
}
