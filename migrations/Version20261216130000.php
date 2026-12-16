<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Feedbacks (design/validated/feedback.md): a short anonymous questionnaire behind a link and a QR code.
 *
 * `feedback_guest_pass` and `feedback_participation` say who has already answered; neither carries an
 * id in order of arrival nor a date, so nothing ties one of their rows to a `feedback_response`.
 */
final class Version20261216130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Feedbacks: the questionnaire, its elements, its answers, its readers';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE feedback_participation (feedback_id INT NOT NULL, user_id INT NOT NULL, INDEX IDX_BFC83CE4D249A887 (feedback_id), INDEX IDX_BFC83CE4A76ED395 (user_id), PRIMARY KEY (feedback_id, user_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE feedback_answer (id INT AUTO_INCREMENT NOT NULL, hidden TINYINT NOT NULL, number SMALLINT DEFAULT NULL, text VARCHAR(500) DEFAULT NULL, picks JSON DEFAULT NULL, response_id INT NOT NULL, element_id INT NOT NULL, INDEX IDX_E7917E6BFBF32840 (response_id), INDEX IDX_E7917E6B1F1F2A24 (element_id), UNIQUE INDEX uniq_feedback_answer_response_element (response_id, element_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE feedback_guest_pass (token_hash VARCHAR(64) NOT NULL, feedback_id INT NOT NULL, INDEX IDX_B6C7A723D249A887 (feedback_id), PRIMARY KEY (feedback_id, token_hash)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE feedback_response (id INT AUTO_INCREMENT NOT NULL, display_key VARCHAR(16) NOT NULL, submission_key VARCHAR(36) NOT NULL, answered_on DATE NOT NULL, feedback_id INT NOT NULL, INDEX IDX_7135A089D249A887 (feedback_id), UNIQUE INDEX uniq_feedback_response_submission (submission_key), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE feedback_element (id INT AUTO_INCREMENT NOT NULL, position SMALLINT NOT NULL, question VARCHAR(300) NOT NULL, required TINYINT NOT NULL, settings JSON NOT NULL, type VARCHAR(20) NOT NULL, feedback_id INT NOT NULL, INDEX IDX_D0197E9AD249A887 (feedback_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE feedback (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(180) NOT NULL, public_title VARCHAR(180) DEFAULT NULL, welcome_enabled TINYINT NOT NULL, welcome_text VARCHAR(500) DEFAULT NULL, thanks VARCHAR(500) DEFAULT NULL, audience VARCHAR(20) NOT NULL, theme VARCHAR(20) NOT NULL, opens_at DATETIME NOT NULL, closes_at DATETIME NOT NULL, revision INT NOT NULL, public_code VARCHAR(8) NOT NULL, last_updated_date DATETIME DEFAULT NULL, program_id INT DEFAULT NULL, owner_id INT NOT NULL, created_by_id INT NOT NULL, inactivated_by_id INT DEFAULT NULL, last_updated_by_id INT DEFAULT NULL, INDEX IDX_D22944583EB8070A (program_id), INDEX IDX_D22944587E3C61F9 (owner_id), INDEX IDX_D2294458B03A8386 (created_by_id), INDEX IDX_D2294458F5A2E305 (inactivated_by_id), INDEX IDX_D2294458E562D849 (last_updated_by_id), UNIQUE INDEX uniq_feedback_public_code (public_code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE feedback_reader (feedback_id INT NOT NULL, user_id INT NOT NULL, INDEX IDX_F173BD72D249A887 (feedback_id), INDEX IDX_F173BD72A76ED395 (user_id), PRIMARY KEY (feedback_id, user_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE feedback_participation ADD CONSTRAINT FK_BFC83CE4D249A887 FOREIGN KEY (feedback_id) REFERENCES feedback (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE feedback_participation ADD CONSTRAINT FK_BFC83CE4A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE feedback_answer ADD CONSTRAINT FK_E7917E6BFBF32840 FOREIGN KEY (response_id) REFERENCES feedback_response (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE feedback_answer ADD CONSTRAINT FK_E7917E6B1F1F2A24 FOREIGN KEY (element_id) REFERENCES feedback_element (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE feedback_guest_pass ADD CONSTRAINT FK_B6C7A723D249A887 FOREIGN KEY (feedback_id) REFERENCES feedback (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE feedback_response ADD CONSTRAINT FK_7135A089D249A887 FOREIGN KEY (feedback_id) REFERENCES feedback (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE feedback_element ADD CONSTRAINT FK_D0197E9AD249A887 FOREIGN KEY (feedback_id) REFERENCES feedback (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE feedback ADD CONSTRAINT FK_D22944583EB8070A FOREIGN KEY (program_id) REFERENCES program (id)');
        $this->addSql('ALTER TABLE feedback ADD CONSTRAINT FK_D22944587E3C61F9 FOREIGN KEY (owner_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE feedback ADD CONSTRAINT FK_D2294458B03A8386 FOREIGN KEY (created_by_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE feedback ADD CONSTRAINT FK_D2294458F5A2E305 FOREIGN KEY (inactivated_by_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE feedback ADD CONSTRAINT FK_D2294458E562D849 FOREIGN KEY (last_updated_by_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE feedback_reader ADD CONSTRAINT FK_F173BD72D249A887 FOREIGN KEY (feedback_id) REFERENCES feedback (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE feedback_reader ADD CONSTRAINT FK_F173BD72A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE feedback_reader');
        $this->addSql('DROP TABLE feedback_answer');
        $this->addSql('DROP TABLE feedback_response');
        $this->addSql('DROP TABLE feedback_element');
        $this->addSql('DROP TABLE feedback_guest_pass');
        $this->addSql('DROP TABLE feedback_participation');
        $this->addSql('DROP TABLE feedback');
    }
}
