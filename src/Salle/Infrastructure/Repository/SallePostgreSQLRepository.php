<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Repository;

use App\Salle\Domain\Interface\SalleRepository;
use App\Salle\Domain\Model\CodeSalle;
use App\Salle\Domain\Model\JoueurId;
use App\Salle\Domain\Model\Salle;
use App\Shared\Infrastructure\Persistance\Colonne;
use App\Shared\Infrastructure\Persistance\InstantSql;
use Doctrine\DBAL\Connection;

/**
 * DBAL direct, dans la transaction du bus de commandes (meme connexion que l'ORM). Les deux lectures prennent
 * `FOR UPDATE` sur la ligne de la salle : la capacite et l'unicite des pseudos sont verifiees par le domaine sous ce
 * verrou. Les contraintes de la base (un joueur dans une seule salle, un pseudo par salle, un hote par salle) sont le
 * filet de securite si un code oublie le verrou.
 */
final readonly class SallePostgreSQLRepository implements SalleRepository
{
    public function __construct(private Connection $connexion)
    {
    }

    public function trouverParCode(CodeSalle $code, \DateTimeImmutable $maintenant): ?Salle
    {
        $ligne = $this->connexion->fetchAssociative(
            'SELECT id, code, cree_le, expire_le, capacite FROM salle WHERE code = :code AND expire_le > :maintenant FOR UPDATE',
            ['code' => $code->valeur(), 'maintenant' => InstantSql::versSql($maintenant)],
        );

        return false === $ligne ? null : $this->hydrater($ligne);
    }

    public function trouverCourante(JoueurId $joueur): ?Salle
    {
        $ligne = $this->connexion->fetchAssociative(
            'SELECT s.id, s.code, s.cree_le, s.expire_le, s.capacite
             FROM salle s JOIN membre_salle m ON m.salle_id = s.id
             WHERE m.joueur_id = :joueur
             FOR UPDATE OF s',
            ['joueur' => $joueur->valeur()],
        );

        return false === $ligne ? null : $this->hydrater($ligne);
    }

    public function codeDisponible(CodeSalle $code): bool
    {
        return false === $this->connexion->fetchOne('SELECT 1 FROM salle WHERE code = :code', ['code' => $code->valeur()]);
    }

    public function enregistrer(Salle $salle): void
    {
        $this->connexion->executeStatement(
            'INSERT INTO salle (id, code, cree_le, expire_le, capacite) VALUES (:id, :code, :cree_le, :expire_le, :capacite)
             ON CONFLICT (id) DO NOTHING',
            [
                'id' => $salle->id()->valeur(),
                'code' => $salle->code()->valeur(),
                'cree_le' => InstantSql::versSql($salle->creeLe()),
                'expire_le' => InstantSql::versSql($salle->expireLe()),
                'capacite' => $salle->capacite(),
            ],
        );

        // Au plus 8 membres : on remplace tout, dans l'ordre d'arrivee (la colonne `ordre` suit l'ordre d'insertion).
        $this->connexion->executeStatement('DELETE FROM membre_salle WHERE salle_id = :salle', ['salle' => $salle->id()->valeur()]);
        foreach ($salle->membres() as $membre) {
            $this->connexion->executeStatement(
                'INSERT INTO membre_salle (salle_id, joueur_id, pseudo, cle_pseudo, rejoint_le, est_hote)
                 VALUES (:salle, :joueur, :pseudo, :cle, :rejoint_le, :est_hote)',
                [
                    'salle' => $salle->id()->valeur(),
                    'joueur' => $membre->joueurId()->valeur(),
                    'pseudo' => $membre->pseudo()->valeur(),
                    'cle' => $membre->pseudo()->cle(),
                    'rejoint_le' => InstantSql::versSql($membre->rejointLe()),
                    'est_hote' => $membre->estHote(),
                ],
                ['est_hote' => \Doctrine\DBAL\ParameterType::BOOLEAN],
            );
        }
    }

    public function supprimer(Salle $salle): void
    {
        // Les membres partent avec elle (`ON DELETE CASCADE`).
        $this->connexion->executeStatement('DELETE FROM salle WHERE id = :id', ['id' => $salle->id()->valeur()]);
    }

    /** @param array<string, mixed> $ligne */
    private function hydrater(array $ligne): Salle
    {
        $id = Colonne::texte($ligne['id']);
        $membres = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT joueur_id, pseudo, rejoint_le, est_hote FROM membre_salle WHERE salle_id = :salle ORDER BY ordre',
            ['salle' => $id],
        ) as $membre) {
            $membres[] = [
                'joueurId' => Colonne::texte($membre['joueur_id']),
                'pseudo' => Colonne::texte($membre['pseudo']),
                'rejointLe' => InstantSql::depuisSql(Colonne::texte($membre['rejoint_le'])),
                'estHote' => true === $membre['est_hote'],
            ];
        }
        return Salle::charger([
            'id' => $id,
            'code' => trim(Colonne::texte($ligne['code'])),
            'creeLe' => InstantSql::depuisSql(Colonne::texte($ligne['cree_le'])),
            'expireLe' => InstantSql::depuisSql(Colonne::texte($ligne['expire_le'])),
            'capacite' => Colonne::entier($ligne['capacite']),
            'membres' => $membres,
        ]);
    }
}
