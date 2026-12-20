<?php

declare(strict_types=1);

namespace App\Tests\Helper\Spy;

use App\Shared\Application\Purge\PurgeurExpires;

/** Espion d'un purgeur : note les instants auxquels on l'a appele, rend un nombre programme. */
final class PurgeurExpiresSpy implements PurgeurExpires
{
    /** @var list<\DateTimeImmutable> */
    public array $instants = [];

    public function __construct(private readonly string $nom, private readonly int $supprimes)
    {
    }

    public function nom(): string
    {
        return $this->nom;
    }

    public function purger(\DateTimeImmutable $maintenant): int
    {
        $this->instants[] = $maintenant;

        return $this->supprimes;
    }
}
