<?php

declare(strict_types=1);

namespace App\Tests\Helper\Jeu;

use App\Salle\Application\Port\LancementDePartie;

/** Double du port `LancementDePartie` : garde les lancements demandes, ou leve l'exception programmee (le jeu refuse). */
final class LancementDePartieEspion implements LancementDePartie
{
    /** @var list<array{partieId: string, jeu: string, membres: list<string>}> */
    private array $lancements = [];
    private ?\Throwable $refus = null;

    public function refuser(\Throwable $refus): void
    {
        $this->refus = $refus;
    }

    public function lancer(string $partieId, string $jeu, array $membres): void
    {
        if (null !== $this->refus) {
            throw $this->refus;
        }
        $this->lancements[] = ['partieId' => $partieId, 'jeu' => $jeu, 'membres' => $membres];
    }

    /** @return list<array{partieId: string, jeu: string, membres: list<string>}> */
    public function lancements(): array
    {
        return $this->lancements;
    }
}
