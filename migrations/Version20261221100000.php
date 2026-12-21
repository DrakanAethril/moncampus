<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The collaborative documents (design/validated/collaborative-office-documents.md §5): the files
 * edited in OnlyOffice and their revisions, the teachers' documents, their shares to a class, the
 * copies and who writes in them - and the travail à faire a share may become.
 */
final class Version20261221100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Collaborative documents: office files, revisions, documents, shares, copies and members';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE collaborative_document (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(180) NOT NULL, template_name VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, deleted_at DATETIME DEFAULT NULL, template_node_id INT DEFAULT NULL, owner_id INT NOT NULL, office_file_id INT NOT NULL, INDEX IDX_D267971E15B5E4EE (template_node_id), INDEX IDX_D267971E7E3C61F9 (owner_id), UNIQUE INDEX UNIQ_D267971EE7971A2E (office_file_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE collaborative_document_co_author (document_id INT NOT NULL, user_id INT NOT NULL, INDEX IDX_6FA17F92C33F7837 (document_id), INDEX IDX_6FA17F92A76ED395 (user_id), PRIMARY KEY (document_id, user_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE collaborative_document_copy (id INT AUTO_INCREMENT NOT NULL, label VARCHAR(180) NOT NULL, position INT NOT NULL, share_id INT NOT NULL, office_file_id INT NOT NULL, INDEX IDX_114E415F2AE63FDB (share_id), UNIQUE INDEX UNIQ_114E415FE7971A2E (office_file_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE collaborative_document_copy_member (id INT AUTO_INCREMENT NOT NULL, copy_id INT NOT NULL, student_id INT NOT NULL, INDEX IDX_97288BBEA8752772 (copy_id), INDEX IDX_97288BBECB944F1A (student_id), UNIQUE INDEX uniq_collab_copy_member (copy_id, student_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE collaborative_document_share (id INT AUTO_INCREMENT NOT NULL, group_batch_name VARCHAR(255) DEFAULT NULL, opens_at DATETIME DEFAULT NULL, editable_until DATETIME DEFAULT NULL, closes_at DATETIME DEFAULT NULL, instructions LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, deleted_at DATETIME DEFAULT NULL, distribution VARCHAR(20) NOT NULL, group_batch_id INT DEFAULT NULL, document_id INT NOT NULL, author_id INT NOT NULL, program_id INT NOT NULL, INDEX IDX_1738C7C9FAAEF205 (group_batch_id), INDEX IDX_1738C7C9C33F7837 (document_id), INDEX IDX_1738C7C9F675F31B (author_id), INDEX IDX_1738C7C93EB8070A (program_id), INDEX idx_collab_share_editable_until (editable_until), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE office_file (id INT AUTO_INCREMENT NOT NULL, token VARCHAR(32) NOT NULL, key_series INT NOT NULL, storage_key VARCHAR(255) NOT NULL, size INT NOT NULL, connected_user_ids JSON NOT NULL, session_started_at DATETIME DEFAULT NULL, last_activity_at DATETIME DEFAULT NULL, last_saved_at DATETIME DEFAULT NULL, checkpoint_requested_at DATETIME DEFAULT NULL, freeze_requested_at DATETIME DEFAULT NULL, freeze_commands_sent_at DATETIME DEFAULT NULL, frozen_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, type VARCHAR(10) NOT NULL, INDEX idx_office_file_freeze (freeze_requested_at), UNIQUE INDEX uniq_office_file_token (token), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE office_file_revision (id INT AUTO_INCREMENT NOT NULL, authors JSON NOT NULL, number INT NOT NULL, reason VARCHAR(12) NOT NULL, storage_key VARCHAR(255) NOT NULL, size INT NOT NULL, created_at DATETIME NOT NULL, editing_key VARCHAR(64) DEFAULT NULL, office_file_id INT NOT NULL, INDEX IDX_92124C3DE7971A2E (office_file_id), UNIQUE INDEX uniq_office_file_revision_number (office_file_id, number), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE collaborative_document ADD CONSTRAINT FK_D267971E15B5E4EE FOREIGN KEY (template_node_id) REFERENCES file_library_node (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE collaborative_document ADD CONSTRAINT FK_D267971E7E3C61F9 FOREIGN KEY (owner_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE collaborative_document ADD CONSTRAINT FK_D267971EE7971A2E FOREIGN KEY (office_file_id) REFERENCES office_file (id)');
        $this->addSql('ALTER TABLE collaborative_document_co_author ADD CONSTRAINT FK_6FA17F92C33F7837 FOREIGN KEY (document_id) REFERENCES collaborative_document (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE collaborative_document_co_author ADD CONSTRAINT FK_6FA17F92A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE collaborative_document_copy ADD CONSTRAINT FK_114E415F2AE63FDB FOREIGN KEY (share_id) REFERENCES collaborative_document_share (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE collaborative_document_copy ADD CONSTRAINT FK_114E415FE7971A2E FOREIGN KEY (office_file_id) REFERENCES office_file (id)');
        $this->addSql('ALTER TABLE collaborative_document_copy_member ADD CONSTRAINT FK_97288BBEA8752772 FOREIGN KEY (copy_id) REFERENCES collaborative_document_copy (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE collaborative_document_copy_member ADD CONSTRAINT FK_97288BBECB944F1A FOREIGN KEY (student_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE collaborative_document_share ADD CONSTRAINT FK_1738C7C9FAAEF205 FOREIGN KEY (group_batch_id) REFERENCES group_batch (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE collaborative_document_share ADD CONSTRAINT FK_1738C7C9C33F7837 FOREIGN KEY (document_id) REFERENCES collaborative_document (id)');
        $this->addSql('ALTER TABLE collaborative_document_share ADD CONSTRAINT FK_1738C7C9F675F31B FOREIGN KEY (author_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE collaborative_document_share ADD CONSTRAINT FK_1738C7C93EB8070A FOREIGN KEY (program_id) REFERENCES program (id)');
        $this->addSql('ALTER TABLE office_file_revision ADD CONSTRAINT FK_92124C3DE7971A2E FOREIGN KEY (office_file_id) REFERENCES office_file (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE assignment ADD collaborative_document_share_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE assignment ADD CONSTRAINT FK_30C544BA548691FF FOREIGN KEY (collaborative_document_share_id) REFERENCES collaborative_document_share (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_30C544BA548691FF ON assignment (collaborative_document_share_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE collaborative_document DROP FOREIGN KEY FK_D267971E15B5E4EE');
        $this->addSql('ALTER TABLE collaborative_document DROP FOREIGN KEY FK_D267971E7E3C61F9');
        $this->addSql('ALTER TABLE collaborative_document DROP FOREIGN KEY FK_D267971EE7971A2E');
        $this->addSql('ALTER TABLE collaborative_document_co_author DROP FOREIGN KEY FK_6FA17F92C33F7837');
        $this->addSql('ALTER TABLE collaborative_document_co_author DROP FOREIGN KEY FK_6FA17F92A76ED395');
        $this->addSql('ALTER TABLE collaborative_document_copy DROP FOREIGN KEY FK_114E415F2AE63FDB');
        $this->addSql('ALTER TABLE collaborative_document_copy DROP FOREIGN KEY FK_114E415FE7971A2E');
        $this->addSql('ALTER TABLE collaborative_document_copy_member DROP FOREIGN KEY FK_97288BBEA8752772');
        $this->addSql('ALTER TABLE collaborative_document_copy_member DROP FOREIGN KEY FK_97288BBECB944F1A');
        $this->addSql('ALTER TABLE collaborative_document_share DROP FOREIGN KEY FK_1738C7C9FAAEF205');
        $this->addSql('ALTER TABLE collaborative_document_share DROP FOREIGN KEY FK_1738C7C9C33F7837');
        $this->addSql('ALTER TABLE collaborative_document_share DROP FOREIGN KEY FK_1738C7C9F675F31B');
        $this->addSql('ALTER TABLE collaborative_document_share DROP FOREIGN KEY FK_1738C7C93EB8070A');
        $this->addSql('ALTER TABLE office_file_revision DROP FOREIGN KEY FK_92124C3DE7971A2E');
        $this->addSql('DROP TABLE collaborative_document');
        $this->addSql('DROP TABLE collaborative_document_co_author');
        $this->addSql('DROP TABLE collaborative_document_copy');
        $this->addSql('DROP TABLE collaborative_document_copy_member');
        $this->addSql('DROP TABLE collaborative_document_share');
        $this->addSql('DROP TABLE office_file');
        $this->addSql('DROP TABLE office_file_revision');
        $this->addSql('ALTER TABLE assignment DROP FOREIGN KEY FK_30C544BA548691FF');
        $this->addSql('DROP INDEX IDX_30C544BA548691FF ON assignment');
        $this->addSql('ALTER TABLE assignment DROP collaborative_document_share_id');
    }
}
