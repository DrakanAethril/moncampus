<?php

declare(strict_types=1);

namespace App\Tests\Service\Wall;

use App\Enum\WallGesture;
use App\Enum\WallRole;
use App\Service\Wall\WallRefusal;
use App\Service\Wall\WallRights;
use PHPUnit\Framework\TestCase;

/**
 * The grid of a wall: three rows (teachers, students, visitors), eight gestures, read strictly.
 */
class WallRightsTest extends TestCase
{
    public function testAWallIsBornReadOnly(): void
    {
        $rights = WallRights::none();

        foreach (WallRole::gridRows() as $row) {
            foreach (WallGesture::cases() as $gesture) {
                self::assertFalse($rights->allows($row, $gesture));
            }
        }
    }

    public function testItRoundTripsThroughItsArrayForm(): void
    {
        $rights = WallRights::fromArray([
            'teacher' => ['card_create', 'card_edit', 'wall_edit'],
            'student' => ['comment', 'card_create'],
        ]);

        self::assertTrue($rights->allows(WallRole::Teacher, WallGesture::WallEdit));
        self::assertTrue($rights->allows(WallRole::Student, WallGesture::Comment));
        self::assertFalse($rights->allows(WallRole::Student, WallGesture::CardEdit));
        self::assertFalse($rights->allows(WallRole::Visitor, WallGesture::CardCreate));
        // Stored in the order of the cases, whatever order it was given in.
        self::assertSame(['teacher' => ['wall_edit', 'card_create', 'card_edit'], 'student' => ['card_create', 'comment'], 'visitor' => []], $rights->toArray());
        self::assertEquals($rights, WallRights::fromArray($rights->toArray()));
    }

    public function testAnUnknownRowOrGestureRefusesTheWholeGrid(): void
    {
        foreach ([['owner' => ['card_create']], ['student' => ['card_fly']], ['student' => 'card_create'], ['student' => [3]]] as $broken) {
            try {
                WallRights::fromArray($broken);
                self::fail('A broken grid was read: '.json_encode($broken));
            } catch (WallRefusal) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testAVisitorNeverRunsTheWall(): void
    {
        $this->expectException(WallRefusal::class);
        WallRights::fromArray(['visitor' => ['wall_edit']]);
    }

    public function testThePresetsOnlyTick(): void
    {
        $contribution = WallRights::contribution();
        foreach ([WallRole::Teacher, WallRole::Student] as $row) {
            self::assertTrue($contribution->allows($row, WallGesture::CardCreate));
            self::assertTrue($contribution->allows($row, WallGesture::Comment));
            self::assertFalse($contribution->allows($row, WallGesture::CardEdit));
        }
        self::assertSame([], $contribution->toArray()['visitor']);

        $collaboration = WallRights::collaboration();
        self::assertFalse($collaboration->allows(WallRole::Teacher, WallGesture::WallEdit));
        self::assertTrue($collaboration->allows(WallRole::Student, WallGesture::ListDelete));
        self::assertSame([], $collaboration->toArray()['visitor']);
    }

    public function testWithoutAVisitorRowDropsItsTicks(): void
    {
        $rights = WallRights::fromArray(['visitor' => ['card_create'], 'student' => ['comment']]);

        self::assertSame(['teacher' => [], 'student' => ['comment'], 'visitor' => []], $rights->withoutVisitors()->toArray());
    }
}
