<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Repository;

use App\Identite\Domain\Interface\JoueurRepository;
use App\Identite\Domain\Model\Joueur;
use App\Identite\Domain\Model\JoueurId;
use App\Shared\Infrastructure\Persistance\Colonne;
use App\Shared\Infrastructure\Persistance\InstantSql;
use Doctrine\DBAL\Connection;

final readonly class JoueurPostgreSQLRepository implements JoueurRepository
{
    public function __construct(private Connection $connexion)
    {
    }

    public function trouverActif(JoueurId $id, \DateTimeImmutable $maintenant): ?Joueur
    {
        $ligne = $this->connexion->fetchAssociative(
            'SELECT id, pseudo, cree_le, expire_le FROM joueur WHERE id = :id AND expire_le > :maintenant FOR UPDATE',
            ['id' => $id->valeur(), 'maintenant' => InstantSql::versSql($maintenant)],
        );
        if (false === $ligne) {
            return null;
        }

        return Joueur::charger([
            'id' => Colonne::texte($ligne['id']),
            'pseudo' => Colonne::texte($ligne['pseudo']),
            'creeLe' => InstantSql::depuisSql(Colonne::texte($ligne['cree_le'])),
            'expireLe' => InstantSql::depuisSql(Colonne::texte($ligne['expire_le'])),
        ]);
    }

    public function enregistrer(Joueur $joueur): void
    {
        $this->connexion->executeStatement(
            'INSERT INTO joueur (id, pseudo, cree_le, expire_le) VALUES (:id, :pseudo, :cree_le, :expire_le)
             ON CONFLICT (id) DO UPDATE SET pseudo = EXCLUDED.pseudo, expire_le = EXCLUDED.expire_le',
            [
                'id' => $joueur->id()->valeur(),
                'pseudo' => $joueur->pseudo()->valeur(),
                'cree_le' => InstantSql::versSql($joueur->creeLe()),
                'expire_le' => InstantSql::versSql($joueur->expireLe()),
            ],
        );
    }
}
