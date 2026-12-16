<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** The history of a collaborative wall (App\Entity\WallEvent), which goes with the wall. */
final class Version20261216120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Collaborative walls: the history of a wall';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE wall_event (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, author_label VARCHAR(255) NOT NULL, type VARCHAR(30) NOT NULL, list_id INT DEFAULT NULL, card_id INT DEFAULT NULL, subject VARCHAR(255) NOT NULL, field VARCHAR(40) DEFAULT NULL, data JSON NOT NULL, file_keys JSON NOT NULL, guest_name VARCHAR(40) DEFAULT NULL, guest_token_hash VARCHAR(64) DEFAULT NULL, wall_id INT NOT NULL, author_id INT DEFAULT NULL, restores_id INT DEFAULT NULL, INDEX IDX_7701B78DC33923F1 (wall_id), INDEX IDX_7701B78DF675F31B (author_id), UNIQUE INDEX UNIQ_7701B78D917F8E3B (restores_id), INDEX wall_event_wall_idx (wall_id, created_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE wall_event ADD CONSTRAINT FK_7701B78DC33923F1 FOREIGN KEY (wall_id) REFERENCES wall (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE wall_event ADD CONSTRAINT FK_7701B78DF675F31B FOREIGN KEY (author_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE wall_event ADD CONSTRAINT FK_7701B78D917F8E3B FOREIGN KEY (restores_id) REFERENCES wall_event (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE wall_event');
    }
}
