<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Loader;

use App\Identite\Application\Loader\JoueurActifDTO;
use App\Identite\Application\Loader\JoueurLoader;
use App\Shared\Infrastructure\Persistance\InstantSql;
use Doctrine\DBAL\Connection;

final readonly class JoueurPostgreSQLLoader implements JoueurLoader
{
    public function __construct(private Connection $connexion)
    {
    }

    public function lireActif(string $id, \DateTimeImmutable $maintenant): ?JoueurActifDTO
    {
        $ligne = $this->connexion->fetchAssociative(
            'SELECT id, pseudo, expire_le FROM joueur WHERE id = :id AND expire_le > :maintenant',
            ['id' => $id, 'maintenant' => InstantSql::versSql($maintenant)],
        );
        if (false === $ligne || !is_string($ligne['id']) || !is_string($ligne['pseudo']) || !is_string($ligne['expire_le'])) {
            return null;
        }

        return new JoueurActifDTO($ligne['id'], $ligne['pseudo'], InstantSql::depuisSql($ligne['expire_le']));
    }
}
