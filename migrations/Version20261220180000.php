<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** JB-015 : les choix de mots des dessinateurs. Table nouvelle : compatible avec la version precedente du code. */
final class Version20261220180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Compteur de choix par mot de « Dessine des mots » (poids effectif = poids du fichier + nombre de choix).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE mot_choix (
            mot varchar(80) PRIMARY KEY,
            nombre integer NOT NULL CHECK (nombre > 0)
        )');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE mot_choix');
    }
}
