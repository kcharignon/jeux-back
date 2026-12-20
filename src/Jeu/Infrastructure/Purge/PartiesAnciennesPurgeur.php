<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Purge;

use App\Shared\Application\Purge\PurgeurExpires;
use App\Shared\Infrastructure\Persistance\InstantSql;
use Doctrine\DBAL\Connection;

/**
 * Une partie n'a pas de date d'expiration : elle vit avec sa salle (moins de 8 h). Une partie dont la salle a disparu
 * (tout le monde est parti, la salle a expire) est orpheline ; on garde 12 h de marge, puis le journal part avec elle (`ON DELETE CASCADE`).
 */
final readonly class PartiesAnciennesPurgeur implements PurgeurExpires
{
    public const VIE_MAXIMALE = '12 hours';

    public function __construct(private Connection $connexion)
    {
    }

    public function nom(): string
    {
        return 'parties';
    }

    public function purger(\DateTimeImmutable $maintenant): int
    {
        return (int) $this->connexion->executeStatement(
            'DELETE FROM partie WHERE cree_le <= :limite',
            ['limite' => InstantSql::versSql($maintenant->modify('-'.self::VIE_MAXIMALE))],
        );
    }
}
