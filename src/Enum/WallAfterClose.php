<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What a wall becomes once its closing date has passed - chosen on each wall
 * (design/validated/collaborative-walls-v2.md §6): still read by everybody it reaches but written
 * by nobody but its creator, or opened by nobody but its creator (and a supervisor).
 */
enum WallAfterClose: string
{
    case ReadOnly = 'read_only';
    case Closed = 'closed';

    public function labelKey(): string
    {
        return match ($this) {
            self::ReadOnly => 'wallAfterCloseReadOnlyLabel',
            self::Closed => 'wallAfterCloseClosedLabel',
        };
    }
}
