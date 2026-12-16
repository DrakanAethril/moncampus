<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Murs collaboratifs : partage avec une option d\'une classe et avec un groupe d\'un lot';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE wall_group (id INT AUTO_INCREMENT NOT NULL, group_index SMALLINT NOT NULL, wall_id INT NOT NULL, group_batch_id INT NOT NULL, INDEX IDX_216FF9EFC33923F1 (wall_id), INDEX IDX_216FF9EFFAAEF205 (group_batch_id), UNIQUE INDEX wall_group_unique (wall_id, group_batch_id, group_index), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE wall_option (id INT AUTO_INCREMENT NOT NULL, wall_id INT NOT NULL, program_id INT NOT NULL, option_id INT NOT NULL, INDEX IDX_817166DBC33923F1 (wall_id), INDEX IDX_817166DB3EB8070A (program_id), INDEX IDX_817166DBA7C41D6F (option_id), UNIQUE INDEX wall_option_unique (wall_id, program_id, option_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE wall_group ADD CONSTRAINT FK_216FF9EFC33923F1 FOREIGN KEY (wall_id) REFERENCES wall (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE wall_group ADD CONSTRAINT FK_216FF9EFFAAEF205 FOREIGN KEY (group_batch_id) REFERENCES group_batch (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE wall_option ADD CONSTRAINT FK_817166DBC33923F1 FOREIGN KEY (wall_id) REFERENCES wall (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE wall_option ADD CONSTRAINT FK_817166DB3EB8070A FOREIGN KEY (program_id) REFERENCES program (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE wall_option ADD CONSTRAINT FK_817166DBA7C41D6F FOREIGN KEY (option_id) REFERENCES `option` (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE wall_option');
        $this->addSql('DROP TABLE wall_group');
    }
}
