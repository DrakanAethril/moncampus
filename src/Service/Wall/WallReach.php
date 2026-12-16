<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Entity\User;
use App\Entity\Wall;

/**
 * Whom a wall is opened to (design/validated/collaborative-walls-v2.md §3): its named people, the
 * students of its classes, and - asked apart - anybody at all when it is public.
 *
 * It answers « does the wall reach this account » and nothing about what they may do there: that
 * is App\Service\Wall\WallAccess's, which reads this first.
 */
class WallReach
{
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

        return false;
    }

    /** Open to anybody by its link: the wall says so, and only a personnel's wall may. */
    public function isPublic(Wall $wall): bool
    {
        return $wall->isPublic() && WallAccess::isStaff($wall->getOwner());
    }
}
