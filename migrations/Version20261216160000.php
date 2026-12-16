<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The closing message of a feedback becomes its author's alone, and required. The feedbacks that had
 * none were shown « Merci ! » by the screen: they now say it themselves.
 */
final class Version20261216160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Feedbacks: the closing message is required';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE feedback SET thanks = 'Merci !' WHERE thanks IS NULL");
        $this->addSql('ALTER TABLE feedback CHANGE thanks thanks VARCHAR(500) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE feedback CHANGE thanks thanks VARCHAR(500) DEFAULT NULL');
    }
}
