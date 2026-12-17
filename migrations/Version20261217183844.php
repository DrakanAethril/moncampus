<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A virtual board shared with colleagues, who show it and change it, and who last changed it. Nobody
 * is named on the boards already there: it was their owner.
 */
final class Version20261217183844 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Virtual board: shared with colleagues';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE class_board_shared_teacher (class_board_id INT NOT NULL, user_id INT NOT NULL, INDEX IDX_C0EB5A5A53229CD5 (class_board_id), INDEX IDX_C0EB5A5AA76ED395 (user_id), PRIMARY KEY (class_board_id, user_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE class_board_shared_teacher ADD CONSTRAINT FK_C0EB5A5A53229CD5 FOREIGN KEY (class_board_id) REFERENCES class_board (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE class_board_shared_teacher ADD CONSTRAINT FK_C0EB5A5AA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE class_board ADD updated_by_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE class_board ADD CONSTRAINT FK_BE810A71896DBBDE FOREIGN KEY (updated_by_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_BE810A71896DBBDE ON class_board (updated_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE class_board_shared_teacher DROP FOREIGN KEY FK_C0EB5A5A53229CD5');
        $this->addSql('ALTER TABLE class_board_shared_teacher DROP FOREIGN KEY FK_C0EB5A5AA76ED395');
        $this->addSql('DROP TABLE class_board_shared_teacher');
        $this->addSql('ALTER TABLE class_board DROP FOREIGN KEY FK_BE810A71896DBBDE');
        $this->addSql('DROP INDEX IDX_BE810A71896DBBDE ON class_board');
        $this->addSql('ALTER TABLE class_board DROP updated_by_id');
    }
}
