<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

use App\Entity\CollaborativeDocument;
use App\Entity\CollaborativeDocumentCopy;
use App\Entity\CollaborativeDocumentShare;
use App\Entity\User;
use App\Enum\OfficeEditorMode;
use Symfony\Component\Clock\ClockInterface;

/**
 * Gathers the facts of CollaborativeDocumentAccess for one person, and asks it. The voter's source,
 * and the screens' when they need the *mode* a copy opens in rather than a yes or a no.
 *
 * A class teacher is read off the class's own teachers, never through
 * StructureAccessChecker::isProgramTeacher(), which lets staff in (§8: administrators and staff are
 * nobody here). A student is a member who is still enrolled in the class, the class still active.
 */
final class CollaborativeDocumentPermissions
{
    public function __construct(
        private readonly ClockInterface $clock,
    ) {
    }

    public function mayWriteDocument(CollaborativeDocument $document, User $user): bool
    {
        return CollaborativeDocumentAccess::mayWriteDocument($document->isOwnedBy($user), $document->isCoAuthor($user), $document->isDeleted());
    }

    public function mayManageDocument(CollaborativeDocument $document, User $user): bool
    {
        return CollaborativeDocumentAccess::mayManageDocument($document->isOwnedBy($user), $document->isDeleted());
    }

    public function mayFollowShare(CollaborativeDocumentShare $share, User $user): bool
    {
        return CollaborativeDocumentAccess::mayFollowShare($this->shareFacts($share, $user));
    }

    public function mayManageShare(CollaborativeDocumentShare $share, User $user): bool
    {
        return CollaborativeDocumentAccess::mayManageShare($this->shareFacts($share, $user));
    }

    public function copyMode(CollaborativeDocumentCopy $copy, User $user, ?\DateTimeImmutable $now = null): ?OfficeEditorMode
    {
        $share = $copy->getShare();
        $program = $share->getProgram();
        $file = $copy->getOfficeFile();
        $isMember = $copy->hasMember($user);

        return CollaborativeDocumentAccess::copy(new CopyAccessFacts(
            isShareAuthor: $share->isAuthoredBy($user),
            isDocumentOwner: $share->getDocument()->isOwnedBy($user),
            isClassTeacher: $program->getTeachers()->contains($user),
            isMember: $isMember,
            isEnrolled: $isMember && null === $program->getInactiveDate() && $program->getStudents()->contains($user),
            opensAt: $share->getOpensAt(),
            editableUntil: $share->getEditableUntil(),
            closesAt: $share->getClosesAt(),
            frozen: null !== $file->getFreezeRequestedAt() || $file->isFrozen(),
            deleted: $share->isDeleted() || $share->getDocument()->isDeleted(),
        ), $now ?? $this->clock->now());
    }

    private function shareFacts(CollaborativeDocumentShare $share, User $user): CopyAccessFacts
    {
        return new CopyAccessFacts(
            isShareAuthor: $share->isAuthoredBy($user),
            isDocumentOwner: $share->getDocument()->isOwnedBy($user),
            isClassTeacher: $share->getProgram()->getTeachers()->contains($user),
            deleted: $share->isDeleted() || $share->getDocument()->isDeleted(),
        );
    }
}
