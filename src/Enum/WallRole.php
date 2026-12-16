<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What somebody is on one collaborative wall. Never stored: App\Service\Wall\WallAccess reads it
 * each time it is asked (design/validated/collaborative-walls-v2.md §4.1).
 *
 * - `Owner` created the wall: everything, always - sharing, rights, dates, history, deletion.
 * - `Teacher`, `Student`, `Visitor` are the three rows of the wall's rights grid
 *   (App\Service\Wall\WallRights): somebody the wall reaches is a Teacher if they hold a personnel
 *   role, a Student if they are a student and nothing more, and a Visitor if they came by the
 *   public link without an account - or with an account that is neither (a tutor, say).
 * - `Supervisor` reads a student's wall without being on it - a teacher of the class
 *   (App\Service\Wall\WallSupervisors) - and writes nothing, whatever the grid and the dates say.
 */
enum WallRole: string
{
    case Owner = 'owner';
    case Teacher = 'teacher';
    case Student = 'student';
    case Visitor = 'visitor';
    case Supervisor = 'supervisor';

    /** @return list<self> the rows of the rights grid, in their order on screen */
    public static function gridRows(): array
    {
        return [self::Teacher, self::Student, self::Visitor];
    }

    public function isGridRow(): bool
    {
        return \in_array($this, self::gridRows(), true);
    }

    public function labelKey(): string
    {
        return match ($this) {
            self::Owner => 'wallRoleOwnerLabel',
            self::Teacher => 'wallRoleTeacherLabel',
            self::Student => 'wallRoleStudentLabel',
            self::Visitor => 'wallRoleVisitorLabel',
            self::Supervisor => 'wallRoleSupervisorLabel',
        };
    }
}
