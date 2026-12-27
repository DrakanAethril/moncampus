<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Evaluation;
use App\Entity\Grade;
use App\Entity\User;
use App\Repository\GradeRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Writes a conversion plan's cells on an evaluation: the grade a student already has is rewritten, a
 * missing one is created. Shared by what turns results into marks - a travail's quiz
 * (AssignmentQuizGradeConverter) and the paper cards (App\Service\AnswerCard\AnswerCardGradeConverter).
 *
 * Never flushes: the evaluation, its grades and the row that points at them are one unit of work.
 *
 * @phpstan-import-type ConversionCell from AssignmentGradeConversionPlan
 */
final readonly class EvaluationGradeWriter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private GradeRepository $grades,
    ) {
    }

    /**
     * @param list<ConversionCell> $cells
     * @param array<int, User>     $students by id; a cell about nobody in it is left out
     */
    public function write(Evaluation $evaluation, array $cells, array $students, User $author): void
    {
        // Only an evaluation that already exists can hold grades - a brand new one has no
        // identifier yet, and Doctrine refuses to bind it as a query parameter at all.
        $existing = [];
        if (null !== $evaluation->getId()) {
            foreach ($this->grades->findForEvaluation($evaluation) as $grade) {
                $student = $grade->getStudent();
                if (null !== $student) {
                    $existing[(int) $student->getId()] = $grade;
                }
            }
        }

        $now = new \DateTimeImmutable();

        foreach ($cells as $cell) {
            $student = $students[$cell['studentId']] ?? null;
            if (null === $student) {
                continue;
            }

            $grade = $existing[$cell['studentId']] ?? null;
            if (null === $grade) {
                $grade = new Grade($evaluation, $student);
                $this->entityManager->persist($grade);
            }

            $grade->setStatus($cell['status'])->setValue($cell['value'])->setGradedBy($author)->setGradedAt($now);
        }
    }
}
