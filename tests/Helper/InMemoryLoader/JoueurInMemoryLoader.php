<?php

declare(strict_types=1);

namespace App\Tests\Helper\InMemoryLoader;

use App\Identite\Application\Loader\JoueurActifDTO;
use App\Identite\Application\Loader\JoueurLoader;

/**
 * Double idiot : il rend ce que le test a programme et note ses appels. Il ne rejoue ni filtre ni expiration (c'est le
 * travail du vrai Loader, teste sur la vraie base).
 */
final class JoueurInMemoryLoader implements JoueurLoader
{
    private ?JoueurActifDTO $reponse = null;
    /** @var list<array{string, \DateTimeImmutable}> */
    private array $appels = [];

    public function programmer(?JoueurActifDTO $reponse): void
    {
        $this->reponse = $reponse;
    }

    public function lireActif(string $id, \DateTimeImmutable $maintenant): ?JoueurActifDTO
    {
        $this->appels[] = [$id, $maintenant];

        return $this->reponse;
    }

    /** @return list<array{string, \DateTimeImmutable}> */
    public function appels(): array
    {
        return $this->appels;
    }
}
