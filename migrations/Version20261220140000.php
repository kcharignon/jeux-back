<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * JB-007 etape 1 (ADR 0011) : journal d'evenements de salle, compteur `seq` sans trou par salle, identifiant public de membre.
 * Aucune release n'avait encore ete publiee (JB-010) : `id_public` est obligatoire des maintenant. Les lignes qui existent deja
 * (bases de developpement) recoivent un identifiant tire dans l'alphabet des codes de salle.
 */
final class Version20261220140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Journal d\'evenements de salle (evenement_salle, salle.derniere_seq) et identifiant public de membre (membre_salle.id_public).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE salle ADD derniere_seq bigint NOT NULL DEFAULT 0');

        $this->addSql('ALTER TABLE membre_salle ADD id_public char(8)');
        // Alphabet des codes (ni I, L, O, 0 ni 1) : on part de l'hexadecimal en majuscules et on remplace 0 et 1 par G et H.
        $this->addSql("UPDATE membre_salle SET id_public = translate(upper(substr(md5(random()::text || joueur_id::text), 1, 8)), '01', 'GH')");
        $this->addSql('ALTER TABLE membre_salle ALTER COLUMN id_public SET NOT NULL');
        $this->addSql('ALTER TABLE membre_salle ADD CONSTRAINT membre_salle_id_public_unique UNIQUE (salle_id, id_public)');

        $this->addSql('CREATE TABLE evenement_salle (
            salle_id uuid NOT NULL REFERENCES salle (id) ON DELETE CASCADE,
            seq bigint NOT NULL,
            type varchar(40) NOT NULL,
            donnees jsonb NOT NULL,
            cree_le timestamp(6) without time zone NOT NULL,
            PRIMARY KEY (salle_id, seq)
        )');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE evenement_salle');
        $this->addSql('ALTER TABLE membre_salle DROP CONSTRAINT membre_salle_id_public_unique');
        $this->addSql('ALTER TABLE membre_salle DROP COLUMN id_public');
        $this->addSql('ALTER TABLE salle DROP COLUMN derniere_seq');
    }
}
