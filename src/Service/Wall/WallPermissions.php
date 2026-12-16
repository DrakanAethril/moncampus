<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Enum\WallGesture;
use App\Enum\WallRole;
use App\Enum\WallWindowState;

/**
 * The whole « qui fait quoi » of a collaborative wall, as one pure function on primitives
 * (design/validated/collaborative-walls-v2.md §4). App\Service\Wall\WallAccess gathers the facts
 * - who the person is on the wall, whether the card is theirs, whether its list is locked, where
 * the wall stands against its dates - and asks here; nothing else decides.
 *
 * In order:
 *
 * 1. the creator does everything, always - whatever the grid, the locks and the dates;
 * 2. a supervisor writes nothing;
 * 3. outside its dates (not yet open, closed, or read-only after the closing) nobody else writes;
 * 4. a locked list refuses every gesture on it and on its cards - commenting is not one;
 * 5. a card awaiting validation is changed by its author and by whoever may run the wall alone;
 * 6. what one wrote oneself follows the right to create: one's card is changed and deleted, one's
 *    list renamed, while the row may create - and one's list is deleted alone only when every card
 *    on it is one's own too;
 * 7. otherwise the grid, row by row.
 */
final class WallPermissions
{
    /**
     * @param bool $mine    the card, list or comment the gesture is about is the person's own
     * @param bool $allMine for a list: every card on it is the person's own
     * @param bool $locked  the list the gesture is about (or the card's list) is locked
     * @param bool $pending the card is awaiting validation
     */
    public static function allows(
        WallRole $role,
        WallGesture $gesture,
        WallRights $rights,
        bool $mine = false,
        bool $allMine = false,
        bool $locked = false,
        WallWindowState $window = WallWindowState::Open,
        bool $pending = false,
    ): bool {
        if (WallRole::Owner === $role) {
            return true;
        }
        if (!$role->isGridRow() || WallWindowState::Open !== $window) {
            return false;
        }
        if (WallRole::Visitor === $role && WallGesture::WallEdit === $gesture) {
            return false;
        }
        if ($locked && $gesture->isStoppedByALock()) {
            return false;
        }

        $granted = $rights->allows($role, $gesture);

        return match ($gesture) {
            WallGesture::CardEdit, WallGesture::CardDelete => $mine
                ? $granted || $rights->allows($role, WallGesture::CardCreate)
                : ($pending ? $rights->allows($role, WallGesture::WallEdit) : $granted),
            WallGesture::ListEdit => $granted || ($mine && $rights->allows($role, WallGesture::ListCreate)),
            WallGesture::ListDelete => $granted || ($mine && $allMine && $rights->allows($role, WallGesture::ListCreate)),
            default => $granted,
        };
    }
}
