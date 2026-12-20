<?php

declare(strict_types=1);

namespace App\Tests\Helper\Spy;

use App\Identite\Application\Port\PseudoDansSalle;

/** Espion du port d'`Identite` vers `Salle` : note les renommages demandes, peut refuser comme le ferait la salle. */
final class PseudoDansSalleSpy implements PseudoDansSalle
{
    /** @var list<array{string, string}> */
    private array $appels = [];
    private ?\Throwable $refus = null;

    public function refuser(\Throwable $refus): void
    {
        $this->refus = $refus;
    }

    public function renommerMembre(string $joueurId, string $pseudo): void
    {
        $this->appels[] = [$joueurId, $pseudo];
        if (null !== $this->refus) {
            throw $this->refus;
        }
    }

    /** @return list<array{string, string}> */
    public function appels(): array
    {
        return $this->appels;
    }
}
