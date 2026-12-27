<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Schéma initial compatible SQLite (local/test) et MySQL / MariaDB (production Infomaniak).
 */
final class Version20261226192219 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Création des tables contact_message et project (SQLite & MySQL/MariaDB)';
    }

    public function up(Schema $schema): void
    {
        if ($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $this->addSql('CREATE TABLE contact_message (id INT AUTO_INCREMENT NOT NULL, full_name VARCHAR(120) NOT NULL, email VARCHAR(180) NOT NULL, company VARCHAR(140) DEFAULT NULL, subject VARCHAR(160) NOT NULL, message LONGTEXT NOT NULL, rgpd_accepted TINYINT(1) NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
            $this->addSql('CREATE TABLE project (id INT AUTO_INCREMENT NOT NULL, slug VARCHAR(120) NOT NULL, position INT NOT NULL, number_label VARCHAR(40) NOT NULL, title VARCHAR(180) NOT NULL, subtitle VARCHAR(255) NOT NULL, category VARCHAR(40) NOT NULL, category_label VARCHAR(80) NOT NULL, discipline VARCHAR(100) NOT NULL, year_label VARCHAR(30) NOT NULL, summary LONGTEXT NOT NULL, context_short LONGTEXT NOT NULL, deliverables_short LONGTEXT NOT NULL, note_label VARCHAR(80) NOT NULL, note_text VARCHAR(160) NOT NULL, mockup VARCHAR(30) NOT NULL, template VARCHAR(30) NOT NULL, cover VARCHAR(255) NOT NULL, cover_alt VARCHAR(255) NOT NULL, description JSON NOT NULL, ingredients JSON NOT NULL, media JSON NOT NULL, tools JSON NOT NULL, external_url VARCHAR(255) DEFAULT NULL, external_label VARCHAR(120) DEFAULT NULL, external_note VARCHAR(255) DEFAULT NULL, published TINYINT(1) NOT NULL, UNIQUE INDEX UNIQ_2FB3D0EE989D9B62 (slug), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

            return;
        }

        $this->addSql('CREATE TABLE contact_message (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, full_name VARCHAR(120) NOT NULL, email VARCHAR(180) NOT NULL, company VARCHAR(140) DEFAULT NULL, subject VARCHAR(160) NOT NULL, message CLOB NOT NULL, rgpd_accepted BOOLEAN NOT NULL, created_at DATETIME NOT NULL)');
        $this->addSql('CREATE TABLE project (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, slug VARCHAR(120) NOT NULL, position INTEGER NOT NULL, number_label VARCHAR(40) NOT NULL, title VARCHAR(180) NOT NULL, subtitle VARCHAR(255) NOT NULL, category VARCHAR(40) NOT NULL, category_label VARCHAR(80) NOT NULL, discipline VARCHAR(100) NOT NULL, year_label VARCHAR(30) NOT NULL, summary CLOB NOT NULL, context_short CLOB NOT NULL, deliverables_short CLOB NOT NULL, note_label VARCHAR(80) NOT NULL, note_text VARCHAR(160) NOT NULL, mockup VARCHAR(30) NOT NULL, template VARCHAR(30) NOT NULL, cover VARCHAR(255) NOT NULL, cover_alt VARCHAR(255) NOT NULL, description CLOB NOT NULL, ingredients CLOB NOT NULL, media CLOB NOT NULL, tools CLOB NOT NULL, external_url VARCHAR(255) DEFAULT NULL, external_label VARCHAR(120) DEFAULT NULL, external_note VARCHAR(255) DEFAULT NULL, published BOOLEAN NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_2FB3D0EE989D9B62 ON project (slug)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE contact_message');
        $this->addSql('DROP TABLE project');
    }
}
