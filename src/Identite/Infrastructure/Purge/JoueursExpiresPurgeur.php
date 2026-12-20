<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Purge;

use App\Shared\Application\Purge\PurgeurExpires;
use App\Shared\Infrastructure\Persistance\InstantSql;
use Doctrine\DBAL\Connection;

final readonly class JoueursExpiresPurgeur implements PurgeurExpires
{
    public function __construct(private Connection $connexion)
    {
    }

    public function nom(): string
    {
        return 'joueurs';
    }

    public function purger(\DateTimeImmutable $maintenant): int
    {
        return (int) $this->connexion->executeStatement('DELETE FROM joueur WHERE expire_le <= :maintenant', ['maintenant' => InstantSql::versSql($maintenant)]);
    }
}
