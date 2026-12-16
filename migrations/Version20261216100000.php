<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Collaborative walls, second version (design/validated/collaborative-walls-v2.md): the rights
 * grid replaces the three « Participation » switches, lists can be locked and carry an author,
 * what a visitor writes carries their pseudonym and token hash, and a wall gets its public code and
 * its access dates.
 *
 * Every existing wall keeps behaving as it did the day before (§9):
 * - on a personnel's wall, the teachers' row is everything a co-animator could do, comments
 *   included if they were on; the students' row is what a participant could do;
 * - on a student's wall, both rows are what a participant could do.
 * A participant could add cards when « Ajout de cartes » was on, change and delete the others' when
 * « Modification des cartes des autres » was, and comment when « Commentaires » was.
 *
 * Portable SQL only: production runs MariaDB, where JSON is a checked LONGTEXT - the grid is
 * written as a string.
 */
final class Version20261216100000 extends AbstractMigration
{
    private const string STAFF = "'ROLE_ADMIN', 'ROLE_TEACHER', 'ROLE_STAFF', 'ROLE_STAFF-LEAD'";

    public function getDescription(): string
    {
        return 'Walls: rights grid, list locks and authors, guest authorship, public code, access dates';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wall_list ADD locked TINYINT NOT NULL, ADD guest_name VARCHAR(40) DEFAULT NULL, ADD guest_token_hash VARCHAR(64) DEFAULT NULL, ADD author_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE wall_list ADD CONSTRAINT FK_82658C39F675F31B FOREIGN KEY (author_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_82658C39F675F31B ON wall_list (author_id)');
        $this->addSql('ALTER TABLE wall_card ADD guest_name VARCHAR(40) DEFAULT NULL, ADD guest_token_hash VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE wall_comment ADD guest_name VARCHAR(40) DEFAULT NULL, ADD guest_token_hash VARCHAR(64) DEFAULT NULL');

        $this->addSql('ALTER TABLE wall ADD rights JSON DEFAULT NULL, ADD public TINYINT NOT NULL, ADD public_code VARCHAR(8) DEFAULT NULL, ADD opens_at DATETIME DEFAULT NULL, ADD closes_at DATETIME DEFAULT NULL, ADD after_close VARCHAR(20) NOT NULL');
        $this->addSql("UPDATE wall SET after_close = 'read_only'");

        // What a participant could do, in the order of App\Enum\WallGesture (CONCAT_WS skips NULLs).
        $participant = "CONCAT_WS(',', IF(w.participants_may_add = 1, '\"card_create\"', NULL), IF(w.participants_may_edit_others = 1, '\"card_edit\"', NULL), IF(w.participants_may_edit_others = 1, '\"card_delete\"', NULL), IF(w.comments_enabled = 1, '\"comment\"', NULL))";
        $manager = "CONCAT('\"wall_edit\",\"list_create\",\"list_edit\",\"list_delete\",\"card_create\",\"card_edit\",\"card_delete\"', IF(w.comments_enabled = 1, ',\"comment\"', ''))";
        $staffOwner = 'JSON_CONTAINS(u.roles, \'"ROLE_ADMIN"\') OR JSON_CONTAINS(u.roles, \'"ROLE_TEACHER"\') OR JSON_CONTAINS(u.roles, \'"ROLE_STAFF"\') OR JSON_CONTAINS(u.roles, \'"ROLE_STAFF-LEAD"\')'
            .' OR EXISTS (SELECT 1 FROM user_group ug JOIN `group` g ON g.id = ug.group_id WHERE ug.user_id = u.id AND g.role IN ('.self::STAFF.'))';

        $this->addSql(
            "UPDATE wall w JOIN `user` u ON u.id = w.owner_id SET w.rights = CONCAT('{\"teacher\":[', IF($staffOwner, $manager, $participant), '],\"student\":[', $participant, '],\"visitor\":[]}')",
        );
        $this->addSql('ALTER TABLE wall MODIFY rights JSON NOT NULL, DROP comments_enabled, DROP participants_may_add, DROP participants_may_edit_others');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_13F5EFF6C487249 ON wall (public_code)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wall_list DROP FOREIGN KEY FK_82658C39F675F31B');
        $this->addSql('DROP INDEX IDX_82658C39F675F31B ON wall_list');
        $this->addSql('ALTER TABLE wall_list DROP locked, DROP guest_name, DROP guest_token_hash, DROP author_id');
        $this->addSql('ALTER TABLE wall_card DROP guest_name, DROP guest_token_hash');
        $this->addSql('ALTER TABLE wall_comment DROP guest_name, DROP guest_token_hash');
        $this->addSql('DROP INDEX UNIQ_13F5EFF6C487249 ON wall');
        $this->addSql('ALTER TABLE wall ADD comments_enabled TINYINT NOT NULL, ADD participants_may_add TINYINT NOT NULL, ADD participants_may_edit_others TINYINT NOT NULL');
        $this->addSql("UPDATE wall SET participants_may_add = IF(JSON_CONTAINS(rights, '\"card_create\"', '$.student'), 1, 0), participants_may_edit_others = IF(JSON_CONTAINS(rights, '\"card_edit\"', '$.student'), 1, 0), comments_enabled = IF(JSON_CONTAINS(rights, '\"comment\"', '$.student'), 1, 0)");
        $this->addSql('ALTER TABLE wall DROP rights, DROP public, DROP public_code, DROP opens_at, DROP closes_at, DROP after_close');
    }
}
