<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ajout de updated_at sur project et journey_entry pour alimenter le lastmod réel de /sitemap.xml
 * (compatible SQLite et MySQL/MariaDB 10.11).
 */
final class Version20261230120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout de updated_at nullable sur project et journey_entry (SQLite & MySQL/MariaDB)';
    }

    public function up(Schema $schema): void
    {
        if ($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $this->addSql('ALTER TABLE project ADD updated_at DATETIME DEFAULT NULL');
            $this->addSql('ALTER TABLE journey_entry ADD updated_at DATETIME DEFAULT NULL');

            return;
        }

        $this->addSql('ALTER TABLE project ADD COLUMN updated_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE journey_entry ADD COLUMN updated_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        if ($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $this->addSql('ALTER TABLE project DROP updated_at');
            $this->addSql('ALTER TABLE journey_entry DROP updated_at');

            return;
        }

        $this->addSql('ALTER TABLE project DROP COLUMN updated_at');
        $this->addSql('ALTER TABLE journey_entry DROP COLUMN updated_at');
    }
}
