<?php

declare(strict_types=1);

namespace App\Tests\Service\CollaborativeDocument;

use App\Enum\OfficeEditorMode;
use App\Service\CollaborativeDocument\CollaborativeDocumentAccess;
use App\Service\CollaborativeDocument\CollaborativeDocumentSchedule;
use App\Service\CollaborativeDocument\CopyAccessFacts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * « Qui fait quoi » (design/validated/collaborative-office-documents.md §8) and the share's dates
 * (§6), on primitives.
 */
final class CollaborativeDocumentAccessTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-12-21 10:00');
    }

    public function testOnlyTheOwnerManagesTheDocumentAndCoAuthorsWriteIt(): void
    {
        self::assertTrue(CollaborativeDocumentAccess::mayWriteDocument(true, false, false));
        self::assertTrue(CollaborativeDocumentAccess::mayWriteDocument(false, true, false));
        self::assertFalse(CollaborativeDocumentAccess::mayWriteDocument(false, false, false));
        self::assertFalse(CollaborativeDocumentAccess::mayWriteDocument(true, false, true));

        self::assertTrue(CollaborativeDocumentAccess::mayManageDocument(true, false));
        self::assertFalse(CollaborativeDocumentAccess::mayManageDocument(false, false));
        self::assertFalse(CollaborativeDocumentAccess::mayManageDocument(true, true));
    }

    public function testTheShareIsFollowedByItsAuthorTheOwnerAndTheClassTeachersAndManagedByItsAuthorAlone(): void
    {
        foreach ([new CopyAccessFacts(isShareAuthor: true), new CopyAccessFacts(isDocumentOwner: true), new CopyAccessFacts(isClassTeacher: true)] as $facts) {
            self::assertTrue(CollaborativeDocumentAccess::mayFollowShare($facts));
        }
        self::assertFalse(CollaborativeDocumentAccess::mayFollowShare(new CopyAccessFacts(isMember: true, isEnrolled: true)));
        self::assertFalse(CollaborativeDocumentAccess::mayFollowShare(new CopyAccessFacts()));
        self::assertFalse(CollaborativeDocumentAccess::mayFollowShare(new CopyAccessFacts(isShareAuthor: true, deleted: true)));

        self::assertTrue(CollaborativeDocumentAccess::mayManageShare(new CopyAccessFacts(isShareAuthor: true)));
        self::assertFalse(CollaborativeDocumentAccess::mayManageShare(new CopyAccessFacts(isDocumentOwner: true)));
        self::assertFalse(CollaborativeDocumentAccess::mayManageShare(new CopyAccessFacts(isClassTeacher: true)));
    }

    public function testTheShareAuthorEditsEvenAfterTheFreezeAndTheOthersOnlyRead(): void
    {
        self::assertSame(OfficeEditorMode::Edit, CollaborativeDocumentAccess::copy(new CopyAccessFacts(isShareAuthor: true, frozen: true, closesAt: $this->now->modify('-1 day')), $this->now));
        self::assertSame(OfficeEditorMode::View, CollaborativeDocumentAccess::copy(new CopyAccessFacts(isDocumentOwner: true), $this->now));
        self::assertSame(OfficeEditorMode::View, CollaborativeDocumentAccess::copy(new CopyAccessFacts(isClassTeacher: true), $this->now));
        self::assertNull(CollaborativeDocumentAccess::copy(new CopyAccessFacts(), $this->now));
        self::assertNull(CollaborativeDocumentAccess::copy(new CopyAccessFacts(isShareAuthor: true, deleted: true), $this->now));
    }

    /** @return iterable<string, array{CopyAccessFacts, ?OfficeEditorMode}> */
    public static function studentCases(): iterable
    {
        $now = new \DateTimeImmutable('2026-12-21 10:00');

        yield 'open, no dates' => [new CopyAccessFacts(isMember: true, isEnrolled: true), OfficeEditorMode::Edit];
        yield 'not a member' => [new CopyAccessFacts(isEnrolled: true), null];
        yield 'left the class' => [new CopyAccessFacts(isMember: true, isEnrolled: false), null];
        yield 'before the opening' => [new CopyAccessFacts(isMember: true, isEnrolled: true, opensAt: $now->modify('+1 minute')), null];
        yield 'at the opening' => [new CopyAccessFacts(isMember: true, isEnrolled: true, opensAt: $now), OfficeEditorMode::Edit];
        yield 'end of editing reached, pass not run yet' => [new CopyAccessFacts(isMember: true, isEnrolled: true, editableUntil: $now), OfficeEditorMode::View];
        yield 'freeze asked' => [new CopyAccessFacts(isMember: true, isEnrolled: true, editableUntil: $now->modify('+1 day'), frozen: true), OfficeEditorMode::View];
        yield 'closed' => [new CopyAccessFacts(isMember: true, isEnrolled: true, editableUntil: $now->modify('-2 days'), closesAt: $now), null];
        yield 'share deleted' => [new CopyAccessFacts(isMember: true, isEnrolled: true, deleted: true), null];
    }

    #[DataProvider('studentCases')]
    public function testAStudentOpensWithinTheShareDates(CopyAccessFacts $facts, ?OfficeEditorMode $expected): void
    {
        self::assertSame($expected, CollaborativeDocumentAccess::copy($facts, $this->now));
    }

    public function testTheDatesFollowEachOtherAndATravailNeedsAnEnd(): void
    {
        $opens = $this->now;
        $editable = $this->now->modify('+1 day');
        $closes = $this->now->modify('+2 days');

        self::assertNull(CollaborativeDocumentSchedule::refusal(null, null, null, false));
        self::assertNull(CollaborativeDocumentSchedule::refusal($opens, $editable, $closes, true));
        self::assertNull(CollaborativeDocumentSchedule::refusal($opens, $editable, $editable, true));
        self::assertSame('collabShareEditableUntilRequiredMessage', CollaborativeDocumentSchedule::refusal($opens, null, null, true));
        self::assertSame('collabShareEditableBeforeOpenMessage', CollaborativeDocumentSchedule::refusal($editable, $opens, null, false));
        self::assertSame('collabShareClosesBeforeEditableMessage', CollaborativeDocumentSchedule::refusal(null, $closes, $editable, false));
        self::assertSame('collabShareClosesBeforeOpenMessage', CollaborativeDocumentSchedule::refusal($closes, null, $opens, false));
    }
}
