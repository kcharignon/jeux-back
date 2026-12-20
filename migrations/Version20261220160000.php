<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** JB-008 : parties et leur journal d'actions. Tables nouvelles : compatible avec la version precedente du code. */
final class Version20261220160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Parties (etat, graine secrete), journal des actions et evenements avec visibilite.';
    }

    public function up(Schema $schema): void
    {
        // Pas de cle etrangere vers `salle` ni `membre_salle` : deux contextes, deux agregats. La salle garde l'identifiant de sa partie.
        $this->addSql('CREATE TABLE partie (
            id uuid PRIMARY KEY,
            jeu varchar(60) NOT NULL,
            graine integer NOT NULL,
            joueurs jsonb NOT NULL,
            cree_le timestamp(6) without time zone NOT NULL,
            etat jsonb NOT NULL,
            derniere_seq integer NOT NULL DEFAULT 0,
            terminee boolean NOT NULL DEFAULT false,
            echeance_le timestamp(6) without time zone NULL
        )');
        // Au redemarrage du serveur temps reel : les parties en cours qui attendent le temps.
        $this->addSql('CREATE INDEX partie_echeance_idx ON partie (echeance_le) WHERE echeance_le IS NOT NULL');

        $this->addSql('CREATE TABLE action_partie (
            partie_id uuid NOT NULL REFERENCES partie (id) ON DELETE CASCADE,
            seq integer NOT NULL,
            action_id varchar(80) NOT NULL,
            type varchar(60) NOT NULL,
            joueur varchar(40) NULL,
            donnees jsonb NOT NULL,
            PRIMARY KEY (partie_id, seq),
            CONSTRAINT action_partie_idempotence UNIQUE (partie_id, action_id)
        )');

        // `destinataire` null : evenement public ; sinon l'identifiant public du seul membre qui le recoit.
        $this->addSql('CREATE TABLE evenement_partie (
            partie_id uuid NOT NULL REFERENCES partie (id) ON DELETE CASCADE,
            seq integer NOT NULL,
            rang integer NOT NULL,
            type varchar(60) NOT NULL,
            destinataire varchar(40) NULL,
            donnees jsonb NOT NULL,
            PRIMARY KEY (partie_id, seq, rang)
        )');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE evenement_partie');
        $this->addSql('DROP TABLE action_partie');
        $this->addSql('DROP TABLE partie');
    }
}
