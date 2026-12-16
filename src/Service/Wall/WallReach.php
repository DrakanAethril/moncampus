<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Entity\User;
use App\Entity\Wall;
use App\Service\ProgramSubsetMembers;

/**
 * Whom a wall is opened to (design/validated/collaborative-walls-v2.md §3): its named people, the
 * students of its classes, of the Options and of the groups it is shared with, and - asked apart -
 * anybody at all when it is public. Classes, Options and groups are read on the day.
 *
 * It answers « does the wall reach this account » and nothing about what they may do there: that
 * is App\Service\Wall\WallAccess's, which reads this first.
 */
class WallReach
{
    public function __construct(private readonly ProgramSubsetMembers $subsets)
    {
    }

    public function reaches(Wall $wall, User $user): bool
    {
        if ($wall->getMembers()->contains($user)) {
            return true;
        }

        foreach ($wall->getPrograms() as $program) {
            if ($program->getStudents()->contains($user)) {
                return true;
            }
        }
        foreach ($wall->getOptions() as $shared) {
            if ($this->subsets->isInOption($shared->getProgram(), $shared->getOption(), $user)) {
                return true;
            }
        }
        foreach ($wall->getGroups() as $shared) {
            if ($this->subsets->isInGroup($shared->getGroupBatch(), $shared->getGroupIndex(), $user)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every student a class, an Option or a group brings, each once - the number the head of the
     * wall counts, the people named apart.
     *
     * @return list<int>
     */
    public function studentIds(Wall $wall): array
    {
        $ids = [];
        foreach ($wall->getPrograms() as $program) {
            foreach ($program->getStudents() as $student) {
                $ids[] = (int) $student->getId();
            }
        }
        foreach ($wall->getOptions() as $shared) {
            array_push($ids, ...$this->subsets->optionStudentIds($shared->getProgram(), $shared->getOption()));
        }
        foreach ($wall->getGroups() as $shared) {
            array_push($ids, ...$this->subsets->groupStudentIds($shared->getGroupBatch(), $shared->getGroupIndex()));
        }

        return array_values(array_unique($ids));
    }

    /** Open to anybody by its link: the wall says so, and only a personnel's wall may. */
    public function isPublic(Wall $wall): bool
    {
        return $wall->isPublic() && WallAccess::isStaff($wall->getOwner());
    }
}
