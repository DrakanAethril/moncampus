<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

use App\Entity\User;

/** One copy a share will make, and for whom: the preview of « Partager à des élèves » and its plan. */
final readonly class PlannedCopy
{
    /** @param list<User> $students */
    public function __construct(
        public string $label,
        public array $students,
    ) {
    }
}
