<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** JB-007 etape 1 : tickets WebSocket (empreinte SHA-256 seulement, usage unique, 30 s). Table nouvelle : compatible avec la version precedente du code. */
final class Version20261220150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tickets WebSocket a usage unique (empreinte SHA-256 du secret, joueur, expiration).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE ticket_realtime (
            empreinte char(64) PRIMARY KEY,
            joueur_id uuid NOT NULL REFERENCES joueur (id) ON DELETE CASCADE,
            expire_le timestamp(6) without time zone NOT NULL
        )');
        $this->addSql('CREATE INDEX ticket_realtime_expire_le_idx ON ticket_realtime (expire_le)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE ticket_realtime');
    }
}
