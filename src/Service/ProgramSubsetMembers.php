<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\GroupBatch;
use App\Entity\Option;
use App\Entity\Program;
use App\Entity\User;
use App\Repository\ProgramStudentOptionRepository;
use Symfony\Contracts\Service\ResetInterface;

/**
 * « Part of a class », read on the day: the students of one of its Options, or those of one group
 * of a saved lot (« Création de groupes »). What a tournament round narrows itself to and what a
 * wall is shared with, so that both mean the same people.
 *
 * - an Option's students are its links today, and only those still in the class;
 * - a group's are the ones the lot holds now, and only those still in the class. A lot deleted
 *   since, or updated to fewer groups, names nobody - never the whole class.
 *
 * The per-person reading of an Option is kept for the request: a wall asks it for each of its
 * cards. Dropped between two, the container outliving a request in worker mode.
 */
class ProgramSubsetMembers implements ResetInterface
{
    /** @var array<string, list<int>> */
    private array $optionsOf = [];

    public function __construct(private readonly ProgramStudentOptionRepository $studentOptions)
    {
    }

    /** @return list<int> */
    public function optionStudentIds(Program $program, Option $option): array
    {
        return $this->stillEnrolled($program, array_map(
            static fn (User $student): int => (int) $student->getId(),
            $this->studentOptions->findStudentsForProgramAndOptions($program, [$option]),
        ));
    }

    /** The same question for one person, without loading the Option's whole list. */
    public function isInOption(Program $program, Option $option, User $student): bool
    {
        if (!$program->getStudents()->contains($student)) {
            return false;
        }

        $options = $this->optionsOf[$program->getId().':'.$student->getId()] ??= array_map(
            static fn (Option $each): int => (int) $each->getId(),
            $this->studentOptions->findOptionsForStudent($program, $student),
        );

        return \in_array($option->getId(), $options, true);
    }

    /** @return list<int> */
    public function groupStudentIds(?GroupBatch $batch, ?int $groupIndex): array
    {
        if (null === $batch || null === $groupIndex) {
            return [];
        }

        return $this->stillEnrolled($batch->getProgram(), $batch->getGroups()[$groupIndex] ?? []);
    }

    public function isInGroup(?GroupBatch $batch, ?int $groupIndex, User $student): bool
    {
        return null !== $batch && null !== $groupIndex
            && \in_array($student->getId(), $batch->getGroups()[$groupIndex] ?? [], true)
            && $batch->getProgram()->getStudents()->contains($student);
    }

    public function reset(): void
    {
        $this->optionsOf = [];
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function stillEnrolled(Program $program, array $ids): array
    {
        $enrolled = [];
        foreach ($program->getStudents() as $student) {
            $enrolled[(int) $student->getId()] = true;
        }

        return array_values(array_filter($ids, static fn (int $id): bool => isset($enrolled[$id])));
    }
}
