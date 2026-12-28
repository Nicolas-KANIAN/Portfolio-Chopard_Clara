<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ajout de la colonne JSON `skills` sur `project` (compatible SQLite et MySQL/MariaDB).
 */
final class Version20261228140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout de project.skills JSON pour les compétences mobilisées distinctes des outils (SQLite & MySQL/MariaDB)';
    }

    public function up(Schema $schema): void
    {
        if ($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $this->addSql('ALTER TABLE project ADD skills JSON DEFAULT NULL');
            $this->addSql("UPDATE project SET skills = '[]' WHERE skills IS NULL");
            $this->addSql('ALTER TABLE project MODIFY skills JSON NOT NULL');

            return;
        }

        $this->addSql('CREATE TEMPORARY TABLE __temp__project AS SELECT id, slug, position, number_label, title, subtitle, category, category_label, discipline, year_label, summary, context_short, deliverables_short, note_label, note_text, mockup, template, cover, cover_alt, description, ingredients, media, tools, external_url, external_label, external_note, published, content_blocks FROM project');
        $this->addSql('DROP TABLE project');
        $this->addSql('CREATE TABLE project (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, slug VARCHAR(120) NOT NULL, position INTEGER NOT NULL, number_label VARCHAR(40) NOT NULL, title VARCHAR(180) NOT NULL, subtitle VARCHAR(255) NOT NULL, category VARCHAR(40) NOT NULL, category_label VARCHAR(80) NOT NULL, discipline VARCHAR(100) NOT NULL, year_label VARCHAR(30) NOT NULL, summary CLOB NOT NULL, context_short CLOB NOT NULL, deliverables_short CLOB NOT NULL, note_label VARCHAR(80) NOT NULL, note_text VARCHAR(160) NOT NULL, mockup VARCHAR(30) NOT NULL, template VARCHAR(30) NOT NULL, cover VARCHAR(255) NOT NULL, cover_alt VARCHAR(255) NOT NULL, description CLOB NOT NULL, ingredients CLOB NOT NULL, media CLOB NOT NULL, tools CLOB NOT NULL, external_url VARCHAR(255) DEFAULT NULL, external_label VARCHAR(120) DEFAULT NULL, external_note VARCHAR(255) DEFAULT NULL, published BOOLEAN NOT NULL, content_blocks CLOB NOT NULL, skills CLOB NOT NULL)');
        $this->addSql("INSERT INTO project (id, slug, position, number_label, title, subtitle, category, category_label, discipline, year_label, summary, context_short, deliverables_short, note_label, note_text, mockup, template, cover, cover_alt, description, ingredients, media, tools, external_url, external_label, external_note, published, content_blocks, skills) SELECT id, slug, position, number_label, title, subtitle, category, category_label, discipline, year_label, summary, context_short, deliverables_short, note_label, note_text, mockup, template, cover, cover_alt, description, ingredients, media, tools, external_url, external_label, external_note, published, content_blocks, '[]' FROM __temp__project");
        $this->addSql('DROP TABLE __temp__project');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_2FB3D0EE989D9B62 ON project (slug)');
    }

    public function down(Schema $schema): void
    {
        if ($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $this->addSql('ALTER TABLE project DROP skills');

            return;
        }

        $this->addSql('CREATE TEMPORARY TABLE __temp__project AS SELECT id, slug, position, number_label, title, subtitle, category, category_label, discipline, year_label, summary, context_short, deliverables_short, note_label, note_text, mockup, template, cover, cover_alt, description, ingredients, media, tools, external_url, external_label, external_note, published, content_blocks FROM project');
        $this->addSql('DROP TABLE project');
        $this->addSql('CREATE TABLE project (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, slug VARCHAR(120) NOT NULL, position INTEGER NOT NULL, number_label VARCHAR(40) NOT NULL, title VARCHAR(180) NOT NULL, subtitle VARCHAR(255) NOT NULL, category VARCHAR(40) NOT NULL, category_label VARCHAR(80) NOT NULL, discipline VARCHAR(100) NOT NULL, year_label VARCHAR(30) NOT NULL, summary CLOB NOT NULL, context_short CLOB NOT NULL, deliverables_short CLOB NOT NULL, note_label VARCHAR(80) NOT NULL, note_text VARCHAR(160) NOT NULL, mockup VARCHAR(30) NOT NULL, template VARCHAR(30) NOT NULL, cover VARCHAR(255) NOT NULL, cover_alt VARCHAR(255) NOT NULL, description CLOB NOT NULL, ingredients CLOB NOT NULL, media CLOB NOT NULL, tools CLOB NOT NULL, external_url VARCHAR(255) DEFAULT NULL, external_label VARCHAR(120) DEFAULT NULL, external_note VARCHAR(255) DEFAULT NULL, published BOOLEAN NOT NULL, content_blocks CLOB NOT NULL)');
        $this->addSql('INSERT INTO project (id, slug, position, number_label, title, subtitle, category, category_label, discipline, year_label, summary, context_short, deliverables_short, note_label, note_text, mockup, template, cover, cover_alt, description, ingredients, media, tools, external_url, external_label, external_note, published, content_blocks) SELECT id, slug, position, number_label, title, subtitle, category, category_label, discipline, year_label, summary, context_short, deliverables_short, note_label, note_text, mockup, template, cover, cover_alt, description, ingredients, media, tools, external_url, external_label, external_note, published, content_blocks FROM __temp__project');
        $this->addSql('DROP TABLE __temp__project');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_2FB3D0EE989D9B62 ON project (slug)');
    }
}
