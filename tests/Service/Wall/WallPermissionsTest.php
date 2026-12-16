<?php

declare(strict_types=1);

namespace App\Tests\Service\Wall;

use App\Enum\WallGesture;
use App\Enum\WallRole;
use App\Enum\WallWindowState;
use App\Service\Wall\WallPermissions;
use App\Service\Wall\WallRights;
use PHPUnit\Framework\TestCase;

/**
 * The whole « qui fait quoi » of a wall as one pure function (design/validated/collaborative-walls-v2.md §4).
 */
class WallPermissionsTest extends TestCase
{
    public function testTheCreatorDoesEverythingWhateverTheGridTheLockOrTheDates(): void
    {
        foreach (WallGesture::cases() as $gesture) {
            foreach (WallWindowState::cases() as $window) {
                self::assertTrue(WallPermissions::allows(WallRole::Owner, $gesture, WallRights::none(), locked: true, window: $window));
            }
        }
    }

    public function testTheSupervisorWritesNothing(): void
    {
        foreach (WallGesture::cases() as $gesture) {
            self::assertFalse(WallPermissions::allows(WallRole::Supervisor, $gesture, $this->everything(), mine: true));
        }
    }

    public function testTheGridIsReadRowByRow(): void
    {
        $rights = WallRights::fromArray(['student' => ['card_edit'], 'teacher' => ['list_create']]);

        self::assertTrue(WallPermissions::allows(WallRole::Student, WallGesture::CardEdit, $rights));
        self::assertFalse(WallPermissions::allows(WallRole::Student, WallGesture::CardCreate, $rights));
        self::assertFalse(WallPermissions::allows(WallRole::Student, WallGesture::CardDelete, $rights));
        self::assertTrue(WallPermissions::allows(WallRole::Teacher, WallGesture::ListCreate, $rights));
        self::assertFalse(WallPermissions::allows(WallRole::Teacher, WallGesture::CardEdit, $rights));
        self::assertFalse(WallPermissions::allows(WallRole::Visitor, WallGesture::CardEdit, $rights));
    }

    public function testOnesOwnCardFollowsTheRightToCreate(): void
    {
        $create = WallRights::fromArray(['student' => ['card_create']]);
        self::assertTrue(WallPermissions::allows(WallRole::Student, WallGesture::CardEdit, $create, mine: true));
        self::assertTrue(WallPermissions::allows(WallRole::Student, WallGesture::CardDelete, $create, mine: true));
        self::assertFalse(WallPermissions::allows(WallRole::Student, WallGesture::CardEdit, $create, mine: false));

        // Unticking « créer » freezes what was written.
        $frozen = WallRights::fromArray(['student' => ['comment']]);
        self::assertFalse(WallPermissions::allows(WallRole::Student, WallGesture::CardEdit, $frozen, mine: true));
        self::assertFalse(WallPermissions::allows(WallRole::Student, WallGesture::CardDelete, $frozen, mine: true));
    }

    public function testOnesOwnListIsDeletedAloneOnlyWhenEveryCardOnItIsOnesOwn(): void
    {
        $create = WallRights::fromArray(['student' => ['list_create']]);

        self::assertTrue(WallPermissions::allows(WallRole::Student, WallGesture::ListEdit, $create, mine: true));
        self::assertTrue(WallPermissions::allows(WallRole::Student, WallGesture::ListDelete, $create, mine: true, allMine: true));
        self::assertFalse(WallPermissions::allows(WallRole::Student, WallGesture::ListDelete, $create, mine: true, allMine: false));
        self::assertTrue(WallPermissions::allows(WallRole::Student, WallGesture::ListDelete, WallRights::fromArray(['student' => ['list_delete']]), mine: false));
    }

    public function testALockedListStopsEveryoneButTheCreatorExceptForComments(): void
    {
        $all = $this->everything();
        foreach ([WallGesture::ListEdit, WallGesture::ListDelete, WallGesture::CardCreate, WallGesture::CardEdit, WallGesture::CardDelete] as $gesture) {
            self::assertFalse(WallPermissions::allows(WallRole::Teacher, $gesture, $all, mine: true, allMine: true, locked: true), $gesture->value);
        }
        self::assertTrue(WallPermissions::allows(WallRole::Teacher, WallGesture::Comment, $all, locked: true));
    }

    public function testOutsideItsDatesNobodyButTheCreatorWrites(): void
    {
        $all = $this->everything();
        foreach ([WallWindowState::NotYetOpen, WallWindowState::ReadOnly, WallWindowState::Closed] as $window) {
            foreach (WallGesture::cases() as $gesture) {
                self::assertFalse(WallPermissions::allows(WallRole::Teacher, $gesture, $all, mine: true, window: $window));
            }
        }
        self::assertTrue(WallPermissions::allows(WallRole::Teacher, WallGesture::CardEdit, $all, window: WallWindowState::Open));
    }

    public function testACardAwaitingValidationIsItsAuthorsAndTheModeratorsAlone(): void
    {
        $edit = WallRights::fromArray(['student' => ['card_create', 'card_edit', 'card_delete']]);
        self::assertFalse(WallPermissions::allows(WallRole::Student, WallGesture::CardEdit, $edit, pending: true));
        self::assertFalse(WallPermissions::allows(WallRole::Student, WallGesture::CardDelete, $edit, pending: true));
        self::assertTrue(WallPermissions::allows(WallRole::Student, WallGesture::CardEdit, $edit, mine: true, pending: true));

        $moderator = WallRights::fromArray(['teacher' => ['wall_edit']]);
        self::assertTrue(WallPermissions::allows(WallRole::Teacher, WallGesture::CardEdit, $moderator, pending: true));
        self::assertTrue(WallPermissions::allows(WallRole::Teacher, WallGesture::CardDelete, $moderator, pending: true));
    }

    public function testAVisitorNeverRunsTheWall(): void
    {
        self::assertFalse(WallPermissions::allows(WallRole::Visitor, WallGesture::WallEdit, $this->everything()));
    }

    private function everything(): WallRights
    {
        $gestures = array_map(static fn (WallGesture $g): string => $g->value, WallGesture::cases());

        return WallRights::fromArray([
            'teacher' => $gestures,
            'student' => $gestures,
            'visitor' => array_values(array_filter($gestures, static fn (string $g): bool => 'wall_edit' !== $g)),
        ]);
    }
}
