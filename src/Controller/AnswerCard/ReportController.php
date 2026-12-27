<?php

declare(strict_types=1);

namespace App\Controller\AnswerCard;

use App\Attribute\RequiresFeature;
use App\Entity\AnswerCardSession;
use App\Entity\Topic;
use App\Enum\AssignmentMissingGradeChoice;
use App\Enum\Feature;
use App\Repository\AnswerCardSessionRepository;
use App\Repository\TopicRepository;
use App\Security\Voter\EvaluationVoter;
use App\Service\AnswerCard\AnswerCardCsvExporter;
use App\Service\AnswerCard\AnswerCardGradeConverter;
use App\Service\AnswerCard\AnswerCardGrading;
use App\Service\AnswerCard\AnswerCardRoster;
use App\Service\AnswerCard\AnswerCardScore;
use App\Service\AssignmentGradeConversionPlan;
use App\Service\PostValue;
use App\Service\QueryValue;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * A session once it is over (design/validated/answer-cards.md): its results, the right answers given
 * afterwards, the CSV, the marks and the deletion.
 */
#[IsGranted(new Expression('is_granted("ROLE_TEACHER") or is_granted("ROLE_ADMIN") or is_granted("ROLE_STAFF") or is_granted("ROLE_STAFF-LEAD")'))]
#[RequiresFeature(Feature::AnswerCards)]
#[Route(requirements: ['id' => '\d+'])]
class ReportController extends AbstractController
{
    use AnswerCardControllerTrait;

    public function __construct(
        private readonly AnswerCardSessionRepository $sessions,
        private readonly AnswerCardRoster $roster,
        private readonly AnswerCardGradeConverter $converter,
        private readonly TopicRepository $topics,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route(path: '/answer-cards/{id}/report', name: 'app_answer_card_report', methods: ['GET'])]
    public function report(int $id, Request $request): Response
    {
        $session = $this->findSession($id, $this->sessions);
        if ($session->isRunning()) {
            return $this->redirectToRoute('app_answer_card_show', ['id' => $id]);
        }
        $questions = $session->getQuestions();
        $students = $this->roster->students($session);

        $rows = [];
        foreach ($session->getUnits() as $unit => $row) {
            $rows[] = [
                'group' => $row['group'],
                'students' => array_values(array_intersect_key($students, array_flip($row['students']))),
                'votes' => array_map(static fn ($question): array => [$question->getFirstVotes()[$unit] ?? null, $question->getSecondVotes()[$unit] ?? null], $questions),
                'score' => AnswerCardScore::of($questions, $unit, $session->getCountedVote(), $session->getMissedCard()),
            ];
        }

        return $this->render('answer_card/report.html.twig', [
            'session' => $session,
            'questions' => $questions,
            'rates' => array_map(static fn ($question): array => [AnswerCardScore::rate($question, 0), AnswerCardScore::rate($question, 1)], $questions),
            'overall' => AnswerCardScore::overall($questions),
            'votedTwice' => AnswerCardScore::votedTwice($questions),
            'rows' => $rows,
            'evaluation' => AnswerCardGradeConverter::activeEvaluation($session),
            'tab' => 'people' === QueryValue::string($request, 'tab') ? 'people' : 'questions',
        ]);
    }

    /** « Quelle était la bonne réponse ? », for a question asked aloud whose answer nobody gave. */
    #[Route(path: '/answer-cards/{id}/questions/{questionId}/answer', name: 'app_answer_card_right_answer', methods: ['POST'], requirements: ['questionId' => '\d+'])]
    public function rightAnswer(int $id, int $questionId, Request $request): Response
    {
        $session = $this->ended($id);
        $this->assertToken(PostValue::string($request, '_token'));
        $option = PostValue::int($request, 'option', -1);
        foreach ($session->getQuestions() as $question) {
            // A quiz's own right answer is the quiz's to say.
            if ($question->getId() === $questionId && null === $question->getCorrectOption() && $option >= 0 && $option < \count($question->getOptions())) {
                $question->setCorrectOption($option);
                $this->entityManager->flush();
                $this->addFlash('success', 'answerCardRightAnswerSavedFlashMessage');
            }
        }

        return $this->redirectToRoute('app_answer_card_report', ['id' => $id]);
    }

    #[Route(path: '/answer-cards/{id}/export.csv', name: 'app_answer_card_export_csv', methods: ['GET'])]
    public function exportCsv(int $id, AnswerCardCsvExporter $exporter): Response
    {
        $session = $this->ended($id);

        return new Response($exporter->export($session), Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, AnswerCardCsvExporter::filename($session)),
        ]);
    }

    /** The « Convertir en notes » dialog, on what the session says of itself. */
    #[Route(path: '/answer-cards/{id}/grades', name: 'app_answer_card_grades', methods: ['GET'])]
    public function gradesForm(int $id): Response
    {
        $session = $this->ended($id);
        $evaluation = AnswerCardGradeConverter::activeEvaluation($session);
        $grading = AnswerCardGrading::ofSession($session);
        $topics = $this->ownTopics($session);
        // One matière held in this class: there is nothing to choose.
        if (null === $grading->topic && 1 === \count($topics)) {
            $grading = new AnswerCardGrading($topics[0], $grading->scale, $grading->coefficient, $grading->countedVote, $grading->missedCard);
        }

        $choices = [];
        foreach ($session->getUnits() as $unit => $row) {
            // Somebody who left after a question or two did answer: they keep the mark of it.
            $away = $session->isAbsent($unit) && 0 === AnswerCardScore::of($session->getQuestions(), $unit, $grading->countedVote, $grading->missedCard)['read'];
            foreach ($away ? $row['students'] : [] as $studentId) {
                $choices[$studentId] = AssignmentMissingGradeChoice::Absent;
            }
        }

        return $this->gradesFragment($session, $grading, $choices, [
            'name' => $evaluation?->getName() ?? ('' !== $session->getTitle() ? $session->getTitle() : 'Cartes réponses du '.$session->getStartedAt()->format('d/m/Y')),
            'date' => ($evaluation?->getDate() ?? $session->getStartedAt())->format('Y-m-d'),
        ]);
    }

    /** Computes again with other settings (`preview`), or writes the marks. A refusal is the dialog again. */
    #[Route(path: '/answer-cards/{id}/grades', name: 'app_answer_card_grades_save', methods: ['POST'])]
    public function saveGrades(int $id, Request $request): Response
    {
        $session = $this->ended($id);
        $this->assertToken(PostValue::string($request, '_token'));

        $grading = $this->readGrading($request, $this->ownTopics($session));
        $choices = [];
        foreach (PostValue::all($request, 'missing') as $studentId => $choice) {
            $read = \is_string($choice) ? AssignmentMissingGradeChoice::tryFrom($choice) : null;
            if (null !== $read) {
                $choices[(int) $studentId] = $read;
            }
        }
        $values = ['name' => PostValue::trimmed($request, 'name'), 'date' => PostValue::trimmed($request, 'date')];
        if (PostValue::bool($request, 'preview')) {
            return $this->gradesFragment($session, $grading, $choices, $values);
        }

        $evaluation = AnswerCardGradeConverter::activeEvaluation($session);
        if (null !== $evaluation && !$this->isGranted(EvaluationVoter::MANAGE, $evaluation)) {
            throw $this->createNotFoundException();
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $values['date']);
        $plan = $grading->isValid() ? $this->converter->plan($session, $grading, $choices) : null;
        $error = match (true) {
            null === $grading->topic => 'answerCardGradesTopicError',
            '' === $values['name'] || mb_strlen($values['name']) > 255 || false === $date || null === $plan => 'answerCardGradesFieldsError',
            !$plan->isComplete() => 'answerCardGradesMissingError',
            default => null,
        };
        if (null !== $error) {
            return $this->gradesFragment($session, $grading, $choices, $values, $error);
        }

        $this->converter->write($session, $grading, $grading->topic, $values['name'], $date, $plan, $this->roster->students($session), $this->currentUser());
        $this->addFlash('success', null === $evaluation ? 'answerCardGradesCreatedFlashMessage' : 'answerCardGradesUpdatedFlashMessage');

        // Not a redirect: the dialog's fetch would follow it, and draw the flash message for nobody.
        return new Response(status: Response::HTTP_CREATED, headers: ['Location' => $this->generateUrl('app_answer_card_report', ['id' => $id])]);
    }

    #[Route(path: '/answer-cards/{id}/delete', name: 'app_answer_card_delete', methods: ['POST'])]
    public function delete(int $id, Request $request): Response
    {
        $session = $this->findSession($id, $this->sessions);
        $this->assertToken(PostValue::string($request, '_token'));
        $this->entityManager->remove($session);
        $this->entityManager->flush();
        $this->addFlash('success', 'answerCardDeletedFlashMessage');

        return $this->redirectToRoute('app_answer_cards');
    }

    private function ended(int $id): AnswerCardSession
    {
        $session = $this->findSession($id, $this->sessions);
        if ($session->isRunning()) {
            throw $this->createNotFoundException();
        }

        return $session;
    }

    /** @return list<Topic> */
    private function ownTopics(AnswerCardSession $session): array
    {
        return $this->topics->findForTeacherInProgram($session->getProgram(), $this->currentUser());
    }

    /**
     * @param array<int, AssignmentMissingGradeChoice> $choices
     * @param array{name: string, date: string}        $values
     */
    private function gradesFragment(AnswerCardSession $session, AnswerCardGrading $grading, array $choices, array $values, ?string $error = null): Response
    {
        $plan = $grading->isValid() ? $this->converter->plan($session, $grading, $choices) : new AssignmentGradeConversionPlan([], []);
        $cells = array_column($plan->cells, null, 'studentId');

        $people = [];
        foreach ($this->roster->byName($session) as ['student' => $student, 'unit' => $unit]) {
            $score = AnswerCardScore::of($session->getQuestions(), $unit, $grading->countedVote, $grading->missedCard);
            $people[] = [
                'student' => $student,
                'group' => $session->getUnits()[$unit]['group'],
                'answered' => $score['read'] > 0,
                'cell' => $cells[(int) $student->getId()] ?? null,
                'choice' => $choices[(int) $student->getId()] ?? null,
            ];
        }

        return $this->render('answer_card/_grades_form.html.twig', $values + [
            'session' => $session,
            'grading' => $grading,
            'topics' => $this->ownTopics($session),
            'people' => $people,
            'evaluation' => AnswerCardGradeConverter::activeEvaluation($session),
            'votedTwice' => AnswerCardScore::votedTwice($session->getQuestions()),
            'unanswered' => \count(array_filter($session->getQuestions(), static fn ($question): bool => null === $question->getCorrectOption())),
            'missingChoices' => AssignmentMissingGradeChoice::cases(),
            'error' => $error,
        ], new Response(status: null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
