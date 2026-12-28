<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Associe de façon idempotente la vignette éditoriale à l'entrée « Graphiste — Team JPO »
 * sur les bases de production déjà peuplées, sans écraser une éventuelle photo personnalisée.
 */
final class Version20261228150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout de la vignette images/parcours/team-jpo.jpg pour Graphiste — Team JPO (idempotent)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('SELECT 1');
    }

    public function postUp(Schema $schema): void
    {
        $this->connection->executeStatement(
            "UPDATE journey_entry SET image = :img, image_alt = :alt WHERE section = 'experiences' AND organization = 'Team JPO' AND title = 'Graphiste' AND (image IS NULL OR image = '')",
            [
                'img' => 'images/parcours/team-jpo.jpg',
                'alt' => 'Bureau de création graphique avec nuancier crème, bordeaux et doré, esquisses d’affiches et supports de salon étudiant pour la Team JPO',
            ]
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('SELECT 1');
    }
}
