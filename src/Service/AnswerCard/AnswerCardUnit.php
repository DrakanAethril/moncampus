<?php

declare(strict_types=1);

namespace App\Service\AnswerCard;

use App\Entity\User;

/** Whoever raises one card: a student, or a group of a saved lot. */
final readonly class AnswerCardUnit
{
    /**
     * @param int        $key      what its number is filed under: the student's id, or the group's rank from 0
     * @param ?int       $group    the group's number as it is read aloud, from 1; null for a student
     * @param list<User> $students
     */
    public function __construct(
        public int $key,
        public int $card,
        public ?int $group,
        public array $students,
    ) {
    }
}
