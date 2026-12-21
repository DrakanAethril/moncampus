<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

/**
 * What CollaborativeDocumentAccess::copy() needs to know about one person and one copy, gathered by
 * the voter. Primitives only, so that each rule of §8 is a test of a few lines.
 */
final readonly class CopyAccessFacts
{
    public function __construct(
        public bool $isShareAuthor = false,
        public bool $isDocumentOwner = false,
        public bool $isClassTeacher = false,
        public bool $isMember = false,
        public bool $isEnrolled = false,
        public ?\DateTimeImmutable $opensAt = null,
        public ?\DateTimeImmutable $editableUntil = null,
        public ?\DateTimeImmutable $closesAt = null,
        // The copy's file asked to freeze or frozen: the freeze is under way or done (§11).
        public bool $frozen = false,
        public bool $deleted = false,
    ) {
    }
}
