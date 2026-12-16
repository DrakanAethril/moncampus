<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * The six things a feedback can ask (design/validated/feedback.md §3) - one screen each on the
 * respondent's phone. `rating` runs from 1 to 10 and is therefore not an NPS, which starts at 0:
 * that word is never written anywhere.
 */
enum FeedbackElementType: string
{
    case Rating = 'rating';
    case Stars = 'stars';
    case Choice = 'choice';
    case Multi = 'multi';
    case Top = 'top';
    case Text = 'text';

    public function labelKey(): string
    {
        return match ($this) {
            self::Rating => 'feedbackTypeRatingLabel',
            self::Stars => 'feedbackTypeStarsLabel',
            self::Choice => 'feedbackTypeChoiceLabel',
            self::Multi => 'feedbackTypeMultiLabel',
            self::Top => 'feedbackTypeTopLabel',
            self::Text => 'feedbackTypeTextLabel',
        };
    }

    /** Answered by picking among the element's own options. */
    public function hasOptions(): bool
    {
        return \in_array($this, [self::Choice, self::Multi, self::Top], true);
    }

    /** The highest value of a number answered, null when the answer is not a number. */
    public function scale(): ?int
    {
        return match ($this) {
            self::Rating => 10,
            self::Stars => 5,
            default => null,
        };
    }

    public function maxOptions(): int
    {
        return self::Choice === $this ? 8 : 12;
    }
}
