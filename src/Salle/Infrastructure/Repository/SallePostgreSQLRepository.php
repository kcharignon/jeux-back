<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Repository;

use App\Salle\Domain\Event\EvenementSalle;
use App\Salle\Domain\Interface\SalleRepository;
use App\Salle\Domain\Model\CodeSalle;
use App\Salle\Domain\Model\JoueurId;
use App\Salle\Domain\Model\Salle;
use App\Shared\Domain\Interface\Clock;
use App\Shared\Infrastructure\Persistance\Colonne;
use App\Shared\Infrastructure\Persistance\InstantSql;
use Doctrine\DBAL\Connection;

/**
 * DBAL direct, dans la transaction du bus de commandes (meme connexion que l'ORM). Les deux lectures prennent
 * `FOR UPDATE` sur la ligne de la salle : la capacite et l'unicite des pseudos sont verifiees par le domaine sous ce
 * verrou. Les contraintes de la base (un joueur dans une seule salle, un pseudo par salle, un hote par salle) sont le
 * filet de securite si un code oublie le verrou.
 *
 * Les evenements leves par l'agregat sont ecrits au journal `evenement_salle` DANS LA MEME TRANSACTION (ADR 0011) : un
 * changement annule n'emet rien, un evenement n'existe jamais sans son changement. `seq` n'a pas de trou : il vient du
 * compteur `salle.derniere_seq`, incremente sous le verrou de la ligne de la salle.
 */
final readonly class SallePostgreSQLRepository implements SalleRepository
{
    /** Evenements gardes par salle : un client plus en retard recoit un instantane (ADR 0011 point 7). */
    public const EVENEMENTS_GARDES = 500;

    public function __construct(private Connection $connexion, private Clock $horloge)
    {
    }

    public function trouverParCode(CodeSalle $code, \DateTimeImmutable $maintenant): ?Salle
    {
        $ligne = $this->connexion->fetchAssociative(
            'SELECT id, code, cree_le, expire_le, capacite, partie_jeu, partie_id FROM salle WHERE code = :code AND expire_le > :maintenant FOR UPDATE',
            ['code' => $code->valeur(), 'maintenant' => InstantSql::versSql($maintenant)],
        );

        return false === $ligne ? null : $this->hydrater($ligne);
    }

    public function trouverCourante(JoueurId $joueur): ?Salle
    {
        $ligne = $this->connexion->fetchAssociative(
            'SELECT s.id, s.code, s.cree_le, s.expire_le, s.capacite, s.partie_jeu, s.partie_id
             FROM salle s JOIN membre_salle m ON m.salle_id = s.id
             WHERE m.joueur_id = :joueur
             FOR UPDATE OF s',
            ['joueur' => $joueur->valeur()],
        );

        return false === $ligne ? null : $this->hydrater($ligne);
    }

    public function trouverParPartie(string $partieId): ?Salle
    {
        $ligne = $this->connexion->fetchAssociative(
            'SELECT id, code, cree_le, expire_le, capacite, partie_jeu, partie_id FROM salle WHERE partie_id = :partie FOR UPDATE',
            ['partie' => $partieId],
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
            'INSERT INTO salle (id, code, cree_le, expire_le, capacite, partie_jeu, partie_id) VALUES (:id, :code, :cree_le, :expire_le, :capacite, :partie_jeu, :partie_id)
             ON CONFLICT (id) DO UPDATE SET partie_jeu = EXCLUDED.partie_jeu, partie_id = EXCLUDED.partie_id',
            [
                'id' => $salle->id()->valeur(),
                'code' => $salle->code()->valeur(),
                'cree_le' => InstantSql::versSql($salle->creeLe()),
                'expire_le' => InstantSql::versSql($salle->expireLe()),
                'capacite' => $salle->capacite(),
                'partie_jeu' => $salle->partie()?->jeu,
                'partie_id' => $salle->partie()?->id,
            ],
        );

        // Au plus 8 membres : on remplace tout, dans l'ordre d'arrivee (la colonne `ordre` suit l'ordre d'insertion).
        $this->connexion->executeStatement('DELETE FROM membre_salle WHERE salle_id = :salle', ['salle' => $salle->id()->valeur()]);
        foreach ($salle->membres() as $membre) {
            $this->connexion->executeStatement(
                'INSERT INTO membre_salle (salle_id, joueur_id, id_public, pseudo, cle_pseudo, rejoint_le, est_hote)
                 VALUES (:salle, :joueur, :id_public, :pseudo, :cle, :rejoint_le, :est_hote)',
                [
                    'salle' => $salle->id()->valeur(),
                    'joueur' => $membre->joueurId()->valeur(),
                    'id_public' => $membre->id()->valeur(),
                    'pseudo' => $membre->pseudo()->valeur(),
                    'cle' => $membre->pseudo()->cle(),
                    'rejoint_le' => InstantSql::versSql($membre->rejointLe()),
                    'est_hote' => $membre->estHote(),
                ],
                ['est_hote' => \Doctrine\DBAL\ParameterType::BOOLEAN],
            );
        }

        $this->journaliser($salle, $salle->tirerEvenements());
    }

    /** @param list<EvenementSalle> $evenements */
    private function journaliser(Salle $salle, array $evenements): void
    {
        if ([] === $evenements) {
            return;
        }

        $id = $salle->id()->valeur();
        $derniere = Colonne::entier($this->connexion->fetchOne(
            'UPDATE salle SET derniere_seq = derniere_seq + :n WHERE id = :id RETURNING derniere_seq',
            ['n' => count($evenements), 'id' => $id],
        ));
        $instant = InstantSql::versSql($this->horloge->maintenant());
        $seq = $derniere - count($evenements);
        foreach ($evenements as $evenement) {
            $this->connexion->executeStatement(
                'INSERT INTO evenement_salle (salle_id, seq, type, donnees, cree_le) VALUES (:salle, :seq, :type, CAST(:donnees AS jsonb), :cree_le)',
                ['salle' => $id, 'seq' => ++$seq, 'type' => $evenement->type(), 'donnees' => json_encode($evenement->donnees(), \JSON_THROW_ON_ERROR), 'cree_le' => $instant],
            );
        }
        $this->connexion->executeStatement('DELETE FROM evenement_salle WHERE salle_id = :salle AND seq <= :limite', ['salle' => $id, 'limite' => $derniere - self::EVENEMENTS_GARDES]);

        // Livre a la validation de la transaction : le processus temps réel se reveille, relit le journal et diffuse. Le code suffit, aucune donnee ne voyage.
        $this->connexion->fetchOne('SELECT pg_notify(\'salle\', :code)', ['code' => $salle->code()->valeur()]);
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
            'SELECT id_public, joueur_id, pseudo, rejoint_le, est_hote FROM membre_salle WHERE salle_id = :salle ORDER BY ordre',
            ['salle' => $id],
        ) as $membre) {
            $membres[] = [
                'id' => Colonne::texte($membre['id_public']),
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
            'partie' => null === $ligne['partie_id'] ? null : ['jeu' => Colonne::texte($ligne['partie_jeu']), 'id' => Colonne::texte($ligne['partie_id'])],
        ]);
    }
}
