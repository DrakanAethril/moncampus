<?php

declare(strict_types=1);

namespace App\Tests\Service\AnswerCard;

use App\Service\AnswerCard\AnswerCardAssignments;
use PHPUnit\Framework\TestCase;

class AnswerCardAssignmentsTest extends TestCase
{
    public function testAnArrivalTakesTheLowestFreeNumberAndADepartureFreesTheirs(): void
    {
        // 12 left with card 2, 14 and 15 arrived: nobody else's paper card changes hands.
        self::assertSame([11 => 1, 14 => 2, 13 => 3, 15 => 4], AnswerCardAssignments::complete([11, 14, 13, 15], [11 => 1, 12 => 2, 13 => 3]));
        self::assertSame([11 => 1, 12 => 2], AnswerCardAssignments::complete([11, 12], []));
    }

    public function testChangingANumberSwapsTheTwoCards(): void
    {
        self::assertSame([11 => 3, 12 => 2, 13 => 1], AnswerCardAssignments::swap([11 => 1, 12 => 2, 13 => 3], 11, 3));
        self::assertSame([11 => 9, 12 => 2], AnswerCardAssignments::swap([11 => 1, 12 => 2], 11, 9), 'a free card is simply taken');
        self::assertSame([11 => 1, 12 => 2], AnswerCardAssignments::swap([11 => 1, 12 => 2], 11, 1));
    }

    public function testFortyCardsAndNoMore(): void
    {
        self::assertFalse(AnswerCardAssignments::overflows(40));
        self::assertTrue(AnswerCardAssignments::overflows(41));
    }
}
