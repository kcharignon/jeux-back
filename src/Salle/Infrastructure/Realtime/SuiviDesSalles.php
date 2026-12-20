<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Realtime;

use App\Shared\Application\Realtime\Connexion;

/**
 * Qui suit quelle salle, dans CE processus (ADR 0003 : un seul). Etat ephemere : un redemarrage le perd, les clients se
 * reconnectent et suivent a nouveau. La presence d'un membre est d'avoir au moins une connexion qui suit la salle.
 */
final class SuiviDesSalles
{
    /** @var array<string, array<int, Abonne>> code de salle, puis identifiant de connexion */
    private array $parSalle = [];

    public function suivre(string $code, Connexion $connexion, string $membreId, int $seq): Abonne
    {
        return $this->parSalle[$code][$connexion->id()] = new Abonne($connexion, $membreId, $seq);
    }

    /** Vrai si la connexion suivait cette salle. */
    public function arreter(string $code, int $connexionId): bool
    {
        if (!isset($this->parSalle[$code][$connexionId])) {
            return false;
        }
        unset($this->parSalle[$code][$connexionId]);
        $this->oublierSiVide($code);

        return true;
    }

    /** @return list<string> les salles que cette connexion suivait */
    public function arreterToutes(int $connexionId): array
    {
        $codes = [];
        foreach (array_keys($this->parSalle) as $code) {
            if ($this->arreter($code, $connexionId)) {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    /** Un membre a quitte la salle : plus aucune de ses connexions ne la suit. */
    public function retirerMembre(string $code, string $membreId): void
    {
        foreach ($this->parSalle[$code] ?? [] as $connexionId => $abonne) {
            if ($abonne->membreId === $membreId) {
                unset($this->parSalle[$code][$connexionId]);
            }
        }
        $this->oublierSiVide($code);
    }

    /** La salle n'existe plus : plus personne ne la suit. */
    public function oublier(string $code): void
    {
        unset($this->parSalle[$code]);
    }

    /** @return list<Abonne> */
    public function abonnes(string $code): array
    {
        return array_values($this->parSalle[$code] ?? []);
    }

    /** @return list<string> */
    public function codes(): array
    {
        return array_keys($this->parSalle);
    }

    /** @return list<string> les identifiants publics des membres presents, tries (ordre stable) */
    public function presents(string $code): array
    {
        $presents = array_values(array_unique(array_map(static fn (Abonne $a): string => $a->membreId, $this->abonnes($code))));
        sort($presents);

        return $presents;
    }

    private function oublierSiVide(string $code): void
    {
        if ([] === ($this->parSalle[$code] ?? [])) {
            $this->oublier($code);
        }
    }
}
