<?php

declare(strict_types=1);

namespace App\Service\AnswerCard;

use App\Entity\AnswerCardSession;
use App\Entity\Evaluation;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\AssignmentMissingGradeChoice;
use App\Enum\EvaluationModality;
use App\Enum\EvaluationStatus;
use App\Enum\EvaluationType;
use App\Service\AssignmentGradeConversionPlan;
use App\Service\AssignmentGradeConversionPlanner;
use App\Service\EvaluationGradeWriter;
use Doctrine\ORM\EntityManagerInterface;

/**
 * « Convertir en notes » (design/validated/answer-cards.md): an evaluation of the gradebook out of a
 * session, one grade per student - in a lot, the group's for each of its members.
 *
 * Nothing is guessed: somebody whose card was never read gets what the teacher says, zero, absent or
 * not evaluated, and until everybody has an answer nothing is written. A second conversion rewrites
 * every grade of the evaluation the first one made.
 */
final readonly class AnswerCardGradeConverter
{
    public function __construct(
        private AssignmentGradeConversionPlanner $planner,
        private EvaluationGradeWriter $gradeWriter,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param array<int, AssignmentMissingGradeChoice> $choices by student id. « Absent » also takes a
     *                                                          member out of a group that did answer.
     */
    public function plan(AnswerCardSession $session, AnswerCardGrading $grading, array $choices): AssignmentGradeConversionPlan
    {
        $rows = [];
        foreach ($session->getUnits() as $unit => $row) {
            $score = AnswerCardScore::of($session->getQuestions(), $unit, $grading->countedVote, $grading->missedCard);
            foreach ($row['students'] as $studentId) {
                $marked = $score['read'] > 0 && !($session->isByGroup() && AssignmentMissingGradeChoice::Absent === ($choices[$studentId] ?? null));
                $rows[] = [
                    'studentId' => $studentId,
                    'pointsEarned' => $marked ? (float) $score['right'] : null,
                    'pointsAvailable' => $marked ? $score['counted'] : null,
                ];
            }
        }

        return $this->planner->plan($rows, $grading->scale, $choices);
    }

    /** The evaluation the marks were written in, unless it has since been taken out of the gradebook. */
    public static function activeEvaluation(AnswerCardSession $session): ?Evaluation
    {
        $evaluation = $session->getEvaluation();

        return null === $evaluation?->getInactiveDate() ? $evaluation : null;
    }

    /** @param array<int, User> $students by id */
    public function write(AnswerCardSession $session, AnswerCardGrading $grading, Topic $topic, string $name, \DateTimeImmutable $date, AssignmentGradeConversionPlan $plan, array $students, User $author): Evaluation
    {
        $evaluation = self::activeEvaluation($session);
        if (null === $evaluation) {
            $evaluation = new Evaluation($topic, $name, $date);
            $evaluation->setCreatedBy($author);
            $evaluation
                ->setType(EvaluationType::Written)
                ->setModality($session->isByGroup() ? EvaluationModality::Group : EvaluationModality::Individual)
                ->setStatus(EvaluationStatus::Planned)
                ->setCountsOutOf20(true)
                // The gradebook's own convention: a day to look the marks over before the class does.
                ->setVisibleAt(new \DateTimeImmutable('+24 hours'));
            $this->entityManager->persist($evaluation);
        } else {
            $evaluation->setTopic($topic);
            $evaluation->setName($name);
            $evaluation->setDate($date);
            $evaluation->setLastUpdatedBy($author);
            $evaluation->setLastUpdatedDate(new \DateTimeImmutable());
        }
        $evaluation->setScale($grading->scale)->setCoefficient($grading->coefficient);

        $this->gradeWriter->write($evaluation, $plan->cells, $students, $author);
        $grading->applyTo($session);
        $session->setEvaluation($evaluation);
        $this->entityManager->flush();

        return $evaluation;
    }
}
