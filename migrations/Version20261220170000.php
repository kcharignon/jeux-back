<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** JB-008 etape 2 : la partie en cours d'une salle. Colonnes facultatives : compatible avec la version precedente du code. */
final class Version20261220170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Partie en cours d\'une salle (salle.partie_jeu, salle.partie_id).';
    }

    public function up(Schema $schema): void
    {
        // Pas de cle etrangere vers `partie` : deux contextes, deux agregats.
        $this->addSql('ALTER TABLE salle ADD partie_jeu varchar(60) NULL');
        $this->addSql('ALTER TABLE salle ADD partie_id uuid NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE salle DROP COLUMN partie_id');
        $this->addSql('ALTER TABLE salle DROP COLUMN partie_jeu');
    }
}
