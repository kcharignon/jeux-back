<?php

declare(strict_types=1);

namespace App\Tests\Helper\Jeu;

use App\Jeu\Application\Port\FinDePartie;

/** Double du port `FinDePartie` : garde les parties dont on a dit qu'elles etaient finies. */
final class FinDePartieEspion implements FinDePartie
{
    /** @var list<string> */
    private array $terminees = [];

    public function terminer(string $partieId): void
    {
        $this->terminees[] = $partieId;
    }

    /** @return list<string> */
    public function terminees(): array
    {
        return $this->terminees;
    }
}
