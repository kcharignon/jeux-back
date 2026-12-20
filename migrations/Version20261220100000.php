<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * JB-005 : joueurs temporaires (ADR 0007) et stockage des compteurs de debit (cache Symfony sur PostgreSQL : partage entre
 * processus, survit a un redemarrage). Les instants sont en UTC, `timestamp` sans fuseau.
 */
final class Version20261220100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Joueurs temporaires et compteurs de limiteurs de debit';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE joueur (
            id UUID NOT NULL,
            pseudo VARCHAR(80) NOT NULL,
            cree_le TIMESTAMP(6) WITHOUT TIME ZONE NOT NULL,
            expire_le TIMESTAMP(6) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY (id)
        )');
        $this->addSql('CREATE INDEX joueur_expire_le_idx ON joueur (expire_le)');
        // Schema exact de Symfony\Component\Cache\Adapter\DoctrineDbalAdapter.
        $this->addSql('CREATE TABLE cache_items (
            item_id VARCHAR(255) NOT NULL,
            item_data BYTEA NOT NULL,
            item_lifetime INT DEFAULT NULL,
            item_time INT NOT NULL,
            PRIMARY KEY (item_id)
        )');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE cache_items');
        $this->addSql('DROP TABLE joueur');
    }
}
