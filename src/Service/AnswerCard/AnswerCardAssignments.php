<?php

declare(strict_types=1);

namespace App\Service\AnswerCard;

use App\Entity\AnswerCardNumbers;
use App\Entity\GroupBatch;
use App\Entity\Program;
use App\Entity\User;
use App\Repository\AnswerCardNumbersRepository;
use App\Service\StudentNameOrder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * « Qui a quelle carte » (design/validated/answer-cards.md): one teacher's numbers for a class, and
 * others, their own, for each lot of it.
 *
 * As long as nothing was launched, printed or changed, the numbers follow the alphabetical order.
 * From then on they are written (settle()) and move only when the teacher moves them: a student who
 * joins takes the lowest free number, one who leaves frees theirs.
 */
final readonly class AnswerCardAssignments
{
    public function __construct(
        private AnswerCardNumbersRepository $numbers,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /** @return list<AnswerCardUnit> in reading order; empty when nobody would hold a card */
    public function units(User $owner, Program $program, ?GroupBatch $batch): array
    {
        $holders = null === $batch ? $this->students($program) : $this->groups($program, $batch);
        $numbers = self::complete(array_keys($holders), $this->numbers->findFor($owner, $program, $batch)?->getNumbers() ?? []);

        $units = [];
        foreach ($holders as $key => $students) {
            $units[] = new AnswerCardUnit($key, $numbers[$key], null === $batch ? null : $key + 1, $students);
        }

        return $units;
    }

    /** More people than cards: nothing can be launched nor printed. */
    public static function overflows(int $holders): bool
    {
        return $holders > AnswerCardDeck::SIZE;
    }

    /**
     * Writes the numbers as they are read now, so that they stop following the alphabet. Flushed by
     * the caller.
     *
     * @param list<AnswerCardUnit> $units
     */
    public function settle(User $owner, Program $program, ?GroupBatch $batch, array $units): void
    {
        $row = $this->numbers->findFor($owner, $program, $batch);
        if (null === $row) {
            $row = new AnswerCardNumbers($owner, $program, $batch);
            $this->entityManager->persist($row);
        }
        $numbers = [];
        foreach ($units as $unit) {
            $numbers[$unit->key] = $unit->card;
        }
        $row->setNumbers($numbers);
    }

    /** Gives somebody another card; whoever held it takes the one they leave. False: nothing to do. */
    public function change(User $owner, Program $program, ?GroupBatch $batch, int $key, int $card): bool
    {
        $units = $this->units($owner, $program, $batch);
        $cards = [];
        foreach ($units as $unit) {
            $cards[$unit->key] = $unit->card;
        }
        if (!AnswerCardDeck::has($card) || !isset($cards[$key]) || self::overflows(\count($units))) {
            return false;
        }

        $swapped = self::swap($cards, $key, $card);
        $this->settle($owner, $program, $batch, array_map(
            static fn (AnswerCardUnit $unit): AnswerCardUnit => new AnswerCardUnit($unit->key, $swapped[$unit->key], $unit->group, $unit->students),
            $units,
        ));

        return true;
    }

    /**
     * Everybody's number: the one written when there is one, the lowest free one otherwise.
     *
     * @param list<int>       $keys
     * @param array<int, int> $written
     *
     * @return array<int, int>
     */
    public static function complete(array $keys, array $written): array
    {
        $kept = array_intersect_key($written, array_flip($keys));
        $taken = array_flip($kept);
        $next = 1;
        $numbers = [];
        foreach ($keys as $key) {
            if (isset($kept[$key])) {
                $numbers[$key] = $kept[$key];
                continue;
            }
            while (isset($taken[$next])) {
                ++$next;
            }
            $numbers[$key] = $next;
            $taken[$next] = $key;
        }

        return $numbers;
    }

    /**
     * @param array<int, int> $numbers
     *
     * @return array<int, int>
     */
    public static function swap(array $numbers, int $key, int $card): array
    {
        $holder = array_search($card, $numbers, true);
        if (false !== $holder) {
            $numbers[$holder] = $numbers[$key];
        }
        $numbers[$key] = $card;

        return $numbers;
    }

    /** @return array<int, list<User>> */
    private function students(Program $program): array
    {
        $students = [];
        foreach (StudentNameOrder::sortStudents($program->getStudents()->toArray()) as $student) {
            $students[(int) $student->getId()] = [$student];
        }

        return $students;
    }

    /**
     * The lot's groups with whoever is still in the class; a group everybody left holds no card, and
     * the others keep the number they are called by.
     *
     * @return array<int, list<User>>
     */
    private function groups(Program $program, GroupBatch $batch): array
    {
        $class = $this->students($program);
        $groups = [];
        foreach ($batch->getGroups() as $rank => $studentIds) {
            $members = array_merge(...array_values(array_intersect_key($class, array_flip($studentIds))));
            if ([] !== $members) {
                $groups[$rank] = $members;
            }
        }

        return $groups;
    }
}
