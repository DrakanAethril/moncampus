<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use App\Enum\FeedbackStatus;

/**
 * When a feedback takes answers (design/validated/feedback.md §4) - pure, on two dates and a moment.
 *
 * The screens stop offering the questionnaire at the closing time; an answer is still taken for
 * ten minutes after it, because the questionnaire is sent in one go at the end: somebody on the last
 * screen when the clock passes must not lose what they wrote.
 */
final class FeedbackSchedule
{
    public const int GRACE_MINUTES = 10;

    public static function status(\DateTimeImmutable $opensAt, \DateTimeImmutable $closesAt, \DateTimeImmutable $now): FeedbackStatus
    {
        return match (true) {
            $now < $opensAt => FeedbackStatus::Scheduled,
            $now < $closesAt => FeedbackStatus::Open,
            default => FeedbackStatus::Closed,
        };
    }

    /** Whether an answer arriving now is recorded: the period, and its grace. */
    public static function takesAnswers(\DateTimeImmutable $opensAt, \DateTimeImmutable $closesAt, \DateTimeImmutable $now): bool
    {
        return $now >= $opensAt && $now < $closesAt->modify('+'.self::GRACE_MINUTES.' minutes');
    }

    /**
     * Where « Prolonger » puts the closing time: counted from the closing time still to come, or
     * from now once it has passed - which reopens the feedback.
     */
    public static function extended(\DateTimeImmutable $closesAt, \DateTimeImmutable $now, int $hours): \DateTimeImmutable
    {
        return max($closesAt, $now)->modify('+'.$hours.' hours');
    }
}
