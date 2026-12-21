<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

/**
 * The three dates of a share, read together (design/validated/collaborative-office-documents.md §6).
 * Pure: answers the translation key of what is wrong, or null.
 */
final class CollaborativeDocumentSchedule
{
    public static function refusal(?\DateTimeImmutable $opensAt, ?\DateTimeImmutable $editableUntil, ?\DateTimeImmutable $closesAt, bool $asAssignment): ?string
    {
        if ($asAssignment && null === $editableUntil) {
            return 'collabShareEditableUntilRequiredMessage';
        }

        if (null !== $opensAt && null !== $editableUntil && $editableUntil <= $opensAt) {
            return 'collabShareEditableBeforeOpenMessage';
        }

        if (null !== $closesAt && null !== $editableUntil && $closesAt < $editableUntil) {
            return 'collabShareClosesBeforeEditableMessage';
        }

        if (null !== $closesAt && null !== $opensAt && $closesAt <= $opensAt) {
            return 'collabShareClosesBeforeOpenMessage';
        }

        return null;
    }
}
