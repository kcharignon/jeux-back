<?php

declare(strict_types=1);

namespace App\Tests\Helper\Spy;

use App\Salle\Application\Port\ProlongationJoueur;

/** Espion du port vers `Identite` : note qui doit etre prolonge jusqu'a quand. */
final class ProlongationJoueurSpy implements ProlongationJoueur
{
    /** @var list<array{string, \DateTimeImmutable}> */
    private array $appels = [];

    public function prolongerJusqua(string $joueurId, \DateTimeImmutable $instant): void
    {
        $this->appels[] = [$joueurId, $instant];
    }

    /** @return list<array{string, \DateTimeImmutable}> */
    public function appels(): array
    {
        return $this->appels;
    }
}
