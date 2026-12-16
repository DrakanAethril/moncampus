<?php

declare(strict_types=1);

namespace App\Enum;

/** Where a feedback stands - read off its two dates by FeedbackSchedule, never stored. */
enum FeedbackStatus: string implements HasBadge
{
    case Scheduled = 'scheduled';
    case Open = 'open';
    case Closed = 'closed';

    public function labelKey(): string
    {
        return match ($this) {
            self::Scheduled => 'feedbackStatusScheduledLabel',
            self::Open => 'feedbackStatusOpenLabel',
            self::Closed => 'feedbackStatusClosedLabel',
        };
    }

    public function badgeTone(): BadgeTone
    {
        return match ($this) {
            self::Scheduled => BadgeTone::Blue,
            self::Open => BadgeTone::Green,
            self::Closed => BadgeTone::Gray,
        };
    }
}
