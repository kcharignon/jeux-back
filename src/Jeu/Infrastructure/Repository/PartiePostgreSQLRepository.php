<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Repository;

use App\Jeu\Domain\Interface\PartieRepository;
use App\Jeu\Domain\Model\Partie;
use App\Jeu\Domain\Model\PartieId;
use App\Shared\Infrastructure\Persistance\Colonne;
use App\Shared\Infrastructure\Persistance\InstantSql;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * DBAL direct, dans la transaction du bus de commandes. `trouver` verrouille la ligne de la partie (`FOR UPDATE`) :
 * deux actions simultanees s'enchainent, jamais ensemble. `enregistrer` garde en plus la version (`derniere_seq`) : si
 * une autre ecriture est passee sans verrou, elle leve plutot que d'ecraser. Le journal (`action_partie`) a une cle
 * (partie, seq) et une cle d'idempotence (partie, action_id) : la base refuse un trou ou un doublon.
 */
final readonly class PartiePostgreSQLRepository implements PartieRepository
{
    public function __construct(private Connection $connexion)
    {
    }

    public function trouver(PartieId $id): ?Partie
    {
        $ligne = $this->connexion->fetchAssociative(
            'SELECT id, jeu, graine, joueurs, cree_le, etat, derniere_seq, terminee, echeance_le FROM partie WHERE id = :id FOR UPDATE',
            ['id' => $id->valeur()],
        );
        if (false === $ligne) {
            return null;
        }

        /** @var list<string> $ids */
        $ids = $this->connexion->fetchFirstColumn('SELECT action_id FROM action_partie WHERE partie_id = :id ORDER BY seq', ['id' => $id->valeur()]);
        /** @var list<string> $joueurs */
        $joueurs = json_decode(Colonne::texte($ligne['joueurs']), true, 512, \JSON_THROW_ON_ERROR);
        /** @var array<string, mixed> $etat */
        $etat = json_decode(Colonne::texte($ligne['etat']), true, 512, \JSON_THROW_ON_ERROR);

        return Partie::charger([
            'id' => Colonne::texte($ligne['id']),
            'jeu' => Colonne::texte($ligne['jeu']),
            'graine' => Colonne::entier($ligne['graine']),
            'joueurs' => $joueurs,
            'creeLe' => InstantSql::depuisSql(Colonne::texte($ligne['cree_le'])),
            'etat' => $etat,
            'seq' => Colonne::entier($ligne['derniere_seq']),
            'terminee' => true === $ligne['terminee'],
            'echeance' => null === $ligne['echeance_le'] ? null : InstantSql::depuisSql(Colonne::texte($ligne['echeance_le'])),
            'idsAppliques' => $ids,
        ]);
    }

    public function enregistrer(Partie $partie): void
    {
        $actions = $partie->tirerActions();
        $evenements = $partie->tirerEvenements();
        $id = $partie->id()->valeur();
        $parametres = [
            'id' => $id,
            'jeu' => $partie->jeu(),
            'graine' => $partie->graine(),
            'joueurs' => json_encode($partie->joueurs(), \JSON_THROW_ON_ERROR),
            'cree_le' => InstantSql::versSql($partie->creeLe()),
            'etat' => json_encode($partie->etat(), \JSON_THROW_ON_ERROR),
            'seq' => $partie->seq(),
            'terminee' => $partie->estTerminee(),
            'echeance' => null === $partie->echeance() ? null : InstantSql::versSql($partie->echeance()),
        ];
        $types = ['terminee' => ParameterType::BOOLEAN];

        // Version lue au chargement : le numero de la premiere action nouvelle moins un (ou le numero actuel si rien n'a ete joue).
        $precedente = [] === $actions ? $partie->seq() : $actions[0]['seq'] - 1;

        // Creation : la ligne n'existe pas encore (sinon cette ecriture ne fait rien).
        $this->connexion->executeStatement(
            'INSERT INTO partie (id, jeu, graine, joueurs, cree_le, etat, derniere_seq, terminee, echeance_le)
             VALUES (:id, :jeu, :graine, CAST(:joueurs AS jsonb), :cree_le, CAST(:etat AS jsonb), :precedente, :terminee, :echeance)
             ON CONFLICT (id) DO NOTHING',
            ['precedente' => $precedente] + $parametres,
            $types,
        );

        if ([] !== $actions) {
            $modifiees = $this->connexion->executeStatement(
                'UPDATE partie SET etat = CAST(:etat AS jsonb), derniere_seq = :seq, terminee = :terminee, echeance_le = :echeance
                 WHERE id = :id AND derniere_seq = :precedente',
                ['precedente' => $precedente] + $parametres,
                $types,
            );
            if (1 !== $modifiees) {
                throw new \LogicException('Partie modifiee entre-temps : la lecture doit se faire sous verrou (`trouver`).');
            }
        }

        foreach ($actions as $element) {
            $this->connexion->executeStatement(
                'INSERT INTO action_partie (partie_id, seq, action_id, type, joueur, donnees) VALUES (:partie, :seq, :action_id, :type, :joueur, CAST(:donnees AS jsonb))',
                [
                    'partie' => $id,
                    'seq' => $element['seq'],
                    'action_id' => $element['action']->id,
                    'type' => $element['action']->type,
                    'joueur' => $element['action']->joueur,
                    'donnees' => json_encode($element['action']->donnees, \JSON_THROW_ON_ERROR),
                ],
            );
        }

        foreach ($evenements as $rang => $element) {
            $this->connexion->executeStatement(
                'INSERT INTO evenement_partie (partie_id, seq, rang, type, destinataire, donnees) VALUES (:partie, :seq, :rang, :type, :destinataire, CAST(:donnees AS jsonb))',
                [
                    'partie' => $id,
                    'seq' => $element['seq'],
                    'rang' => $rang,
                    'type' => $element['evenement']->type,
                    'destinataire' => $element['evenement']->destinataire,
                    'donnees' => json_encode($element['evenement']->donnees, \JSON_THROW_ON_ERROR),
                ],
            );
        }

        if ([] !== $actions || [] !== $evenements) {
            // Livre a la validation de la transaction : le serveur temps reel se reveille, relit le journal, diffuse et rearme ses minuteries.
            $this->connexion->fetchOne('SELECT pg_notify(\'partie\', :id)', ['id' => $id]);
        }
    }
}
