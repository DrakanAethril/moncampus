<?php

declare(strict_types=1);

namespace App\Tests\Service\Feedback;

use App\Enum\FeedbackStatus;
use App\Service\Feedback\FeedbackSchedule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FeedbackScheduleTest extends TestCase
{
    #[DataProvider('moments')]
    public function testTheStateIsReadOnTheClock(string $now, FeedbackStatus $status, bool $takesAnswers): void
    {
        $opensAt = new \DateTimeImmutable('2026-12-16 16:30');
        $closesAt = new \DateTimeImmutable('2026-12-18 20:00');
        $now = new \DateTimeImmutable($now);

        self::assertSame($status, FeedbackSchedule::status($opensAt, $closesAt, $now));
        self::assertSame($takesAnswers, FeedbackSchedule::takesAnswers($opensAt, $closesAt, $now));
    }

    /** @return iterable<string, array{string, FeedbackStatus, bool}> */
    public static function moments(): iterable
    {
        yield 'the second before it opens' => ['2026-12-16 16:29:59', FeedbackStatus::Scheduled, false];
        yield 'the second it opens' => ['2026-12-16 16:30:00', FeedbackStatus::Open, true];
        yield 'the second before it closes' => ['2026-12-18 19:59:59', FeedbackStatus::Open, true];
        yield 'closed, within the grace' => ['2026-12-18 20:09:59', FeedbackStatus::Closed, true];
        yield 'closed, past the grace' => ['2026-12-18 20:10:00', FeedbackStatus::Closed, false];
    }

    public function testExtendingCountsFromTheClosingStillToComeOrFromNow(): void
    {
        $closesAt = new \DateTimeImmutable('2026-12-18 20:00');

        self::assertEquals(new \DateTimeImmutable('2026-12-19 20:00'), FeedbackSchedule::extended($closesAt, new \DateTimeImmutable('2026-12-18 09:00'), 24));
        self::assertEquals(new \DateTimeImmutable('2026-12-21 10:00'), FeedbackSchedule::extended($closesAt, new \DateTimeImmutable('2026-12-20 10:00'), 24));
    }
}
