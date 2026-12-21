<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

use App\Entity\User;

/** One person's share of the changes made to a copy, for its contribution bar. */
final readonly class Contribution
{
    public function __construct(
        public User $user,
        public int $changes,
        public int $percent,
        public bool $member,
    ) {
    }
}
