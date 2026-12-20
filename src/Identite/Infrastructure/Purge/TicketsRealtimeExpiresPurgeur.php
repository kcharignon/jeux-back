<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Purge;

use App\Shared\Application\Purge\PurgeurExpires;
use App\Shared\Infrastructure\Persistance\InstantSql;
use Doctrine\DBAL\Connection;

/** Un ticket jamais presente (page fermee, reseau coupe) reste en base : on les efface une fois expires. */
final readonly class TicketsRealtimeExpiresPurgeur implements PurgeurExpires
{
    public function __construct(private Connection $connexion)
    {
    }

    public function nom(): string
    {
        return 'tickets realtime';
    }

    public function purger(\DateTimeImmutable $maintenant): int
    {
        return (int) $this->connexion->executeStatement('DELETE FROM ticket_realtime WHERE expire_le <= :maintenant', ['maintenant' => InstantSql::versSql($maintenant)]);
    }
}
