<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Purge;

use App\Shared\Application\Purge\PurgeurExpires;
use App\Shared\Infrastructure\Persistance\InstantSql;
use Doctrine\DBAL\Connection;

/** Les membres partent avec leur salle (`ON DELETE CASCADE`). */
final readonly class SallesExpireesPurgeur implements PurgeurExpires
{
    public function __construct(private Connection $connexion)
    {
    }

    public function nom(): string
    {
        return 'salles';
    }

    public function purger(\DateTimeImmutable $maintenant): int
    {
        return (int) $this->connexion->executeStatement('DELETE FROM salle WHERE expire_le <= :maintenant', ['maintenant' => InstantSql::versSql($maintenant)]);
    }
}
