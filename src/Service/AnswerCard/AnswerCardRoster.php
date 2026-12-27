<?php

declare(strict_types=1);

namespace App\Service\AnswerCard;

use App\Entity\AnswerCardSession;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\StudentNameOrder;

/** The people behind a session's units, read once for a whole screen. */
final readonly class AnswerCardRoster
{
    public function __construct(private UserRepository $users)
    {
    }

    /** @return array<int, User> by id */
    public function students(AnswerCardSession $session): array
    {
        $ids = array_merge(...array_column($session->getUnits(), 'students'));
        $students = [];
        foreach ([] === $ids ? [] : $this->users->findBy(['id' => $ids]) as $student) {
            $students[(int) $student->getId()] = $student;
        }

        return $students;
    }

    /**
     * Each student with the unit they answered in, by surname.
     *
     * @return list<array{student: User, unit: int}>
     */
    public function byName(AnswerCardSession $session): array
    {
        $students = $this->students($session);
        $rows = [];
        foreach ($session->getUnits() as $unit => $row) {
            foreach ($row['students'] as $id) {
                if (isset($students[$id])) {
                    $rows[] = ['student' => $students[$id], 'unit' => $unit];
                }
            }
        }

        return StudentNameOrder::sort($rows, static fn (array $row): User => $row['student']);
    }

    /** As the class calls them: « Zoé M. ». */
    public static function shortName(User $student): string
    {
        return $student->getShortDisplayName() ?? $student->getUsername();
    }
}
