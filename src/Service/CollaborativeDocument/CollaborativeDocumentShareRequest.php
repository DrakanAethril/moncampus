<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

use App\Entity\GroupBatch;
use App\Entity\Program;
use App\Enum\CollaborativeDocumentDistribution;

/** What « Partager à des élèves » submits, read and typed by the controller. */
final readonly class CollaborativeDocumentShareRequest
{
    /** @param list<int> $selectedStudentIds */
    public function __construct(
        public Program $program,
        public CollaborativeDocumentDistribution $distribution,
        public ?GroupBatch $groupBatch = null,
        public array $selectedStudentIds = [],
        public ?\DateTimeImmutable $opensAt = null,
        public ?\DateTimeImmutable $editableUntil = null,
        public ?\DateTimeImmutable $closesAt = null,
        public ?string $instructions = null,
        public bool $asAssignment = false,
    ) {
    }
}
