<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

use App\Enum\OfficeEditorMode;

/**
 * « Qui fait quoi » (design/validated/collaborative-office-documents.md §8), the whole of it, on
 * primitives. Read by App\Security\Voter\CollaborativeDocumentVoter and by nothing else.
 *
 * | Who                              | On the document                     | On a share and its copies |
 * |----------------------------------|-------------------------------------|---------------------------|
 * | Owner                            | everything                          | shares to their classes; reads the co-authors' shares |
 * | Co-author                        | writes, shares to their own classes | their shares are theirs   |
 * | Author of a share                | -                                   | edits every copy, before and after the freeze |
 * | Teachers of the share's class    | -                                   | read every copy           |
 * | Student member of a copy         | -                                   | edits from the opening to the freeze, reads until the closing, while enrolled |
 * | Anybody else, administrators and staff included | 404                  | 404                       |
 */
final class CollaborativeDocumentAccess
{
    /** Writes in the document and shares it to one of their own classes. */
    public static function mayWriteDocument(bool $isOwner, bool $isCoAuthor, bool $deleted): bool
    {
        return !$deleted && ($isOwner || $isCoAuthor);
    }

    /** Renames it, sets its co-authors, deletes it. */
    public static function mayManageDocument(bool $isOwner, bool $deleted): bool
    {
        return !$deleted && $isOwner;
    }

    /** Reads a share's follow-up: its author, the document's owner, the teachers of its class. */
    public static function mayFollowShare(CopyAccessFacts $facts): bool
    {
        return !$facts->deleted && ($facts->isShareAuthor || $facts->isDocumentOwner || $facts->isClassTeacher);
    }

    /** Every gesture of §6 and §7 on a share: its author alone. */
    public static function mayManageShare(CopyAccessFacts $facts): bool
    {
        return !$facts->deleted && $facts->isShareAuthor;
    }

    /**
     * How this person opens this copy now, or null: they do not.
     *
     * The dates are permissions (§3): a student opens in editing between « Ouvert à partir du » and
     * the freeze, in reading from the freeze to « Accessible jusqu'au ». A freeze asked counts as
     * done for whoever opens next (§11.1), and so does « Modifiable jusqu'au » reached before the
     * scheduled pass has run.
     */
    public static function copy(CopyAccessFacts $facts, \DateTimeImmutable $now): ?OfficeEditorMode
    {
        if ($facts->deleted) {
            return null;
        }

        if ($facts->isShareAuthor) {
            return OfficeEditorMode::Edit;
        }

        if ($facts->isDocumentOwner || $facts->isClassTeacher) {
            return OfficeEditorMode::View;
        }

        if (!$facts->isMember || !$facts->isEnrolled) {
            return null;
        }

        if (null !== $facts->opensAt && $now < $facts->opensAt) {
            return null;
        }

        if (null !== $facts->closesAt && $now >= $facts->closesAt) {
            return null;
        }

        if ($facts->frozen || (null !== $facts->editableUntil && $now >= $facts->editableUntil)) {
            return OfficeEditorMode::View;
        }

        return OfficeEditorMode::Edit;
    }
}
