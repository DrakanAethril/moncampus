<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * « Cartes réponses » (design/validated/answer-cards.md): the sessions and their questions, and who
 * holds which paper card.
 */
final class Version20261227063643 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Answer cards: sessions, questions and card numbers';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE answer_card_numbers (id INT AUTO_INCREMENT NOT NULL, numbers JSON NOT NULL, owner_id INT NOT NULL, program_id INT NOT NULL, group_batch_id INT DEFAULT NULL, INDEX IDX_82223F6D7E3C61F9 (owner_id), INDEX IDX_82223F6D3EB8070A (program_id), INDEX IDX_82223F6DFAAEF205 (group_batch_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE answer_card_question (id INT AUTO_INCREMENT NOT NULL, correct_option SMALLINT DEFAULT NULL, first_votes JSON NOT NULL, second_votes JSON DEFAULT NULL, position SMALLINT NOT NULL, statement LONGTEXT NOT NULL, options JSON NOT NULL, image_storage_key VARCHAR(255) DEFAULT NULL, session_id INT NOT NULL, INDEX IDX_4160A2E6613FECDF (session_id), UNIQUE INDEX uniq_answer_card_question_position (session_id, position), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE answer_card_session (id INT AUTO_INCREMENT NOT NULL, batch_name VARCHAR(255) DEFAULT NULL, absent_units JSON NOT NULL, position SMALLINT NOT NULL, round SMALLINT NOT NULL, phase VARCHAR(10) NOT NULL, show_spread TINYINT NOT NULL, show_answer TINYINT NOT NULL, show_names TINYINT NOT NULL, called_unit SMALLINT DEFAULT NULL, called_student_id INT DEFAULT NULL, revision INT NOT NULL, started_at DATETIME NOT NULL, ended_at DATETIME DEFAULT NULL, graded TINYINT NOT NULL, scale DOUBLE PRECISION NOT NULL, coefficient DOUBLE PRECISION NOT NULL, counted_vote VARCHAR(10) NOT NULL, missed_card VARCHAR(10) NOT NULL, mode VARCHAR(10) NOT NULL, title VARCHAR(255) NOT NULL, units JSON NOT NULL, topic_id INT DEFAULT NULL, evaluation_id INT DEFAULT NULL, owner_id INT NOT NULL, program_id INT NOT NULL, INDEX IDX_25F820401F55203D (topic_id), INDEX IDX_25F82040456C5646 (evaluation_id), INDEX IDX_25F820407E3C61F9 (owner_id), INDEX IDX_25F820403EB8070A (program_id), INDEX idx_answer_card_session_owner_started (owner_id, started_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE answer_card_numbers ADD CONSTRAINT FK_82223F6D7E3C61F9 FOREIGN KEY (owner_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE answer_card_numbers ADD CONSTRAINT FK_82223F6D3EB8070A FOREIGN KEY (program_id) REFERENCES program (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE answer_card_numbers ADD CONSTRAINT FK_82223F6DFAAEF205 FOREIGN KEY (group_batch_id) REFERENCES group_batch (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE answer_card_question ADD CONSTRAINT FK_4160A2E6613FECDF FOREIGN KEY (session_id) REFERENCES answer_card_session (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE answer_card_session ADD CONSTRAINT FK_25F820401F55203D FOREIGN KEY (topic_id) REFERENCES topic (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE answer_card_session ADD CONSTRAINT FK_25F82040456C5646 FOREIGN KEY (evaluation_id) REFERENCES evaluation (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE answer_card_session ADD CONSTRAINT FK_25F820407E3C61F9 FOREIGN KEY (owner_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE answer_card_session ADD CONSTRAINT FK_25F820403EB8070A FOREIGN KEY (program_id) REFERENCES program (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE answer_card_numbers DROP FOREIGN KEY FK_82223F6D7E3C61F9');
        $this->addSql('ALTER TABLE answer_card_numbers DROP FOREIGN KEY FK_82223F6D3EB8070A');
        $this->addSql('ALTER TABLE answer_card_numbers DROP FOREIGN KEY FK_82223F6DFAAEF205');
        $this->addSql('ALTER TABLE answer_card_question DROP FOREIGN KEY FK_4160A2E6613FECDF');
        $this->addSql('ALTER TABLE answer_card_session DROP FOREIGN KEY FK_25F820401F55203D');
        $this->addSql('ALTER TABLE answer_card_session DROP FOREIGN KEY FK_25F82040456C5646');
        $this->addSql('ALTER TABLE answer_card_session DROP FOREIGN KEY FK_25F820407E3C61F9');
        $this->addSql('ALTER TABLE answer_card_session DROP FOREIGN KEY FK_25F820403EB8070A');
        $this->addSql('DROP TABLE answer_card_numbers');
        $this->addSql('DROP TABLE answer_card_question');
        $this->addSql('DROP TABLE answer_card_session');
    }
}
