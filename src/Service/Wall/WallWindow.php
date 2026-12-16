<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Entity\Wall;
use App\Enum\WallAfterClose;
use App\Enum\WallWindowState;

/**
 * Where a wall stands against its access dates (design/validated/collaborative-walls-v2.md §6).
 * Read at every gesture, never stored and never set by a scheduled task: a closing date passes on
 * its own.
 *
 * The opening is inclusive, the closing exclusive: a wall closing at 18:00 is no longer written at
 * 18:00.
 */
final class WallWindow
{
    public function stateAt(Wall $wall, \DateTimeImmutable $now): WallWindowState
    {
        return self::state($wall->getOpensAt(), $wall->getClosesAt(), $wall->getAfterClose(), $now);
    }

    public static function state(?\DateTimeImmutable $opensAt, ?\DateTimeImmutable $closesAt, WallAfterClose $afterClose, \DateTimeImmutable $now): WallWindowState
    {
        if (null !== $opensAt && $now < $opensAt) {
            return WallWindowState::NotYetOpen;
        }

        if (null !== $closesAt && $now >= $closesAt) {
            return WallAfterClose::Closed === $afterClose ? WallWindowState::Closed : WallWindowState::ReadOnly;
        }

        return WallWindowState::Open;
    }
}
