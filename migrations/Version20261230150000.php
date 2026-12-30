<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Index SQL secondaires pour accélérer les listes publiques/admin et les requêtes RGPD
 * (compatible SQLite et MySQL/MariaDB 10.11).
 */
final class Version20261230150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout des index secondaires sur project, journey_entry et contact_message (SQLite & MySQL/MariaDB)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX idx_project_published_position ON project (published, position)');
        $this->addSql('CREATE INDEX idx_journey_section_published_position ON journey_entry (section, is_published, position)');
        $this->addSql('CREATE INDEX idx_contact_read_created ON contact_message (is_read, created_at)');
    }

    public function down(Schema $schema): void
    {
        if ($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $this->addSql('DROP INDEX idx_project_published_position ON project');
            $this->addSql('DROP INDEX idx_journey_section_published_position ON journey_entry');
            $this->addSql('DROP INDEX idx_contact_read_created ON contact_message');

            return;
        }

        $this->addSql('DROP INDEX idx_project_published_position');
        $this->addSql('DROP INDEX idx_journey_section_published_position');
        $this->addSql('DROP INDEX idx_contact_read_created');
    }
}
