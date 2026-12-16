<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Where a wall stands against its access dates (design/validated/collaborative-walls-v2.md §6),
 * read at every gesture by App\Service\Wall\WallWindow and never stored.
 *
 * - `NotYetOpen`: before the opening - nobody but the creator (and a supervisor) reads it.
 * - `Open`: between the two dates, or with none - the grid applies.
 * - `ReadOnly`: after the closing, on a wall set to « Lecture seule » - read, written by nobody
 *   but the creator.
 * - `Closed`: after the closing, on a wall set to « Fermé » - opened by nobody but the creator
 *   (and a supervisor).
 */
enum WallWindowState: string implements HasBadge
{
    case NotYetOpen = 'not_yet_open';
    case Open = 'open';
    case ReadOnly = 'read_only';
    case Closed = 'closed';

    /** May somebody the wall reaches - not its creator - read it now? */
    public function isReadable(): bool
    {
        return self::Open === $this || self::ReadOnly === $this;
    }

    public function labelKey(): string
    {
        return match ($this) {
            self::NotYetOpen => 'wallWindowNotYetOpenLabel',
            self::Open => 'wallWindowOpenLabel',
            self::ReadOnly => 'wallWindowReadOnlyLabel',
            self::Closed => 'wallWindowClosedLabel',
        };
    }

    public function badgeTone(): BadgeTone
    {
        return match ($this) {
            self::NotYetOpen => BadgeTone::Blue,
            self::Open => BadgeTone::Green,
            self::ReadOnly => BadgeTone::Gold,
            self::Closed => BadgeTone::Gray,
        };
    }
}
