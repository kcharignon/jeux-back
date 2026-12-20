<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** JB-006 : salles et membres. Tables nouvelles : compatible avec la version precedente du code (le retour arriere remet le code, pas le schema). */
final class Version20261220120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Salles temporaires et leurs membres (un joueur dans une seule salle, un pseudo par salle, un hote par salle).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE salle (
            id uuid PRIMARY KEY,
            code char(6) NOT NULL,
            cree_le timestamp(6) without time zone NOT NULL,
            expire_le timestamp(6) without time zone NOT NULL,
            capacite smallint NOT NULL,
            CONSTRAINT salle_code_unique UNIQUE (code)
        )');
        $this->addSql('CREATE INDEX salle_expire_le_idx ON salle (expire_le)');

        // `joueur_id` est la cle : un joueur n'est que dans une salle. Pas de cle etrangere vers `joueur` : deux contextes, deux agregats.
        $this->addSql('CREATE TABLE membre_salle (
            joueur_id uuid PRIMARY KEY,
            salle_id uuid NOT NULL REFERENCES salle (id) ON DELETE CASCADE,
            pseudo varchar(80) NOT NULL,
            cle_pseudo text NOT NULL,
            rejoint_le timestamp(6) without time zone NOT NULL,
            est_hote boolean NOT NULL,
            ordre bigint GENERATED ALWAYS AS IDENTITY,
            CONSTRAINT membre_salle_pseudo_unique UNIQUE (salle_id, cle_pseudo)
        )');
        $this->addSql('CREATE UNIQUE INDEX membre_salle_un_hote ON membre_salle (salle_id) WHERE est_hote');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE membre_salle');
        $this->addSql('DROP TABLE salle');
    }
}
