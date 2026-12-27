<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Tables d'administration et contenus éditables (SQLite local/test et MySQL/MariaDB Infomaniak).
 */
final class Version20261227160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout de admin_user, journey_entry, site_content et contact_message.is_read (SQLite & MySQL/MariaDB)';
    }

    public function up(Schema $schema): void
    {
        if ($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $this->addSql('CREATE TABLE admin_user (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL, last_login_at DATETIME DEFAULT NULL, UNIQUE INDEX UNIQ_AD8A54A9E7927C74 (email), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
            $this->addSql('CREATE TABLE journey_entry (id INT AUTO_INCREMENT NOT NULL, section VARCHAR(30) NOT NULL, title VARCHAR(180) NOT NULL, organization VARCHAR(180) NOT NULL, period VARCHAR(80) NOT NULL, badge VARCHAR(80) DEFAULT NULL, bullets JSON NOT NULL, skills JSON NOT NULL, image VARCHAR(255) DEFAULT NULL, image_alt VARCHAR(255) DEFAULT NULL, is_portrait TINYINT(1) DEFAULT 0 NOT NULL, is_upcoming TINYINT(1) DEFAULT 0 NOT NULL, position INT NOT NULL, is_published TINYINT(1) DEFAULT 1 NOT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
            $this->addSql('CREATE TABLE site_content (id INT AUTO_INCREMENT NOT NULL, content_key VARCHAR(80) NOT NULL, payload JSON NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_SITE_CONTENT_KEY (content_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
            $this->addSql('ALTER TABLE contact_message ADD is_read TINYINT(1) DEFAULT 0 NOT NULL');

            return;
        }

        $this->addSql('CREATE TABLE admin_user (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, email VARCHAR(180) NOT NULL, roles CLOB NOT NULL, password VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL, last_login_at DATETIME DEFAULT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_AD8A54A9E7927C74 ON admin_user (email)');
        $this->addSql('CREATE TABLE journey_entry (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, section VARCHAR(30) NOT NULL, title VARCHAR(180) NOT NULL, organization VARCHAR(180) NOT NULL, period VARCHAR(80) NOT NULL, badge VARCHAR(80) DEFAULT NULL, bullets CLOB NOT NULL, skills CLOB NOT NULL, image VARCHAR(255) DEFAULT NULL, image_alt VARCHAR(255) DEFAULT NULL, is_portrait BOOLEAN DEFAULT 0 NOT NULL, is_upcoming BOOLEAN DEFAULT 0 NOT NULL, position INTEGER NOT NULL, is_published BOOLEAN DEFAULT 1 NOT NULL)');
        $this->addSql('CREATE TABLE site_content (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, content_key VARCHAR(80) NOT NULL, payload CLOB NOT NULL, updated_at DATETIME NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_SITE_CONTENT_KEY ON site_content (content_key)');
        $this->addSql('ALTER TABLE contact_message ADD COLUMN is_read BOOLEAN DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        if ($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $this->addSql('DROP TABLE admin_user');
            $this->addSql('DROP TABLE journey_entry');
            $this->addSql('DROP TABLE site_content');
            $this->addSql('ALTER TABLE contact_message DROP is_read');

            return;
        }

        $this->addSql('DROP TABLE admin_user');
        $this->addSql('DROP TABLE journey_entry');
        $this->addSql('DROP TABLE site_content');
        $this->addSql('CREATE TEMPORARY TABLE __temp__contact_message AS SELECT id, full_name, email, company, subject, message, rgpd_accepted, created_at FROM contact_message');
        $this->addSql('DROP TABLE contact_message');
        $this->addSql('CREATE TABLE contact_message (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, full_name VARCHAR(120) NOT NULL, email VARCHAR(180) NOT NULL, company VARCHAR(140) DEFAULT NULL, subject VARCHAR(160) NOT NULL, message CLOB NOT NULL, rgpd_accepted BOOLEAN NOT NULL, created_at DATETIME NOT NULL)');
        $this->addSql('INSERT INTO contact_message (id, full_name, email, company, subject, message, rgpd_accepted, created_at) SELECT id, full_name, email, company, subject, message, rgpd_accepted, created_at FROM __temp__contact_message');
        $this->addSql('DROP TABLE __temp__contact_message');
    }
}
