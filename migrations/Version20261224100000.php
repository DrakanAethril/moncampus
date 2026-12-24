<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * What a teacher's public course address answers with (App\Enum\OnlineCoursePageMode), and their own
 * site's address when it sends there. Every page there is stays drawn by the platform.
 */
final class Version20261224100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A public course page may lead to the teacher\'s own site instead';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE online_course_page ADD mode VARCHAR(20) DEFAULT 'platform' NOT NULL, ADD external_url VARCHAR(500) DEFAULT NULL");
        // The default served the existing rows only: the entity always writes a value.
        $this->addSql('ALTER TABLE online_course_page CHANGE mode mode VARCHAR(20) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE online_course_page DROP mode, DROP external_url');
    }
}
