<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Realtime;

use App\Shared\Application\Realtime\Connexion;

/**
 * Qui suit quelle partie, dans CE processus (ADR 0003 : un seul). Etat ephemere : un redemarrage le perd, les clients se
 * reconnectent et refont `game.join`, qui donne l'etat entier.
 */
final class SuiviDesParties
{
    /** @var array<string, array<int, AbonneDePartie>> identifiant de partie, puis identifiant de connexion */
    private array $parPartie = [];

    public function suivre(string $partieId, Connexion $connexion, string $membreId, int $seq): AbonneDePartie
    {
        return $this->parPartie[$partieId][$connexion->id()] = new AbonneDePartie($connexion, $membreId, $seq);
    }

    public function abonne(string $partieId, int $connexionId): ?AbonneDePartie
    {
        return $this->parPartie[$partieId][$connexionId] ?? null;
    }

    /** Vrai si la connexion suivait cette partie. */
    public function arreter(string $partieId, int $connexionId): bool
    {
        if (!isset($this->parPartie[$partieId][$connexionId])) {
            return false;
        }
        unset($this->parPartie[$partieId][$connexionId]);
        $this->oublierSiVide($partieId);

        return true;
    }

    public function arreterToutes(int $connexionId): void
    {
        foreach (array_keys($this->parPartie) as $partieId) {
            $this->arreter($partieId, $connexionId);
        }
    }

    /** La partie n'existe plus : plus personne ne la suit. */
    public function oublier(string $partieId): void
    {
        unset($this->parPartie[$partieId]);
    }

    /** @return list<AbonneDePartie> */
    public function abonnes(string $partieId): array
    {
        return array_values($this->parPartie[$partieId] ?? []);
    }

    /** @return list<string> */
    public function parties(): array
    {
        return array_keys($this->parPartie);
    }

    private function oublierSiVide(string $partieId): void
    {
        if ([] === ($this->parPartie[$partieId] ?? [])) {
            $this->oublier($partieId);
        }
    }
}
