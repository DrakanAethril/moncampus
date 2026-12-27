<?php

declare(strict_types=1);

namespace App\Controller\AnswerCard;

use App\Attribute\RequiresFeature;
use App\Entity\AnswerCardSession;
use App\Entity\GroupBatch;
use App\Entity\Program;
use App\Entity\QuizFolder;
use App\Entity\QuizTemplate;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\AnswerCardMode;
use App\Enum\Feature;
use App\Repository\AnswerCardSessionRepository;
use App\Repository\GroupBatchRepository;
use App\Repository\QuizFolderRepository;
use App\Repository\QuizTemplateRepository;
use App\Repository\TopicRepository;
use App\Service\AnswerCard\AnswerCardLauncher;
use App\Service\AnswerCard\AnswerCardLaunchException;
use App\Service\AnswerCard\AnswerCardQuizReader;
use App\Service\AnswerCard\AnswerCardScore;
use App\Service\ClassBoard\ClassBoardPrograms;
use App\Service\LibraryPickerTree;
use App\Service\PostValue;
use App\Service\QueryValue;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Outils › Cartes réponses (design/validated/answer-cards.md): launching a flash question or a quiz,
 * and the sessions already played.
 */
#[IsGranted(new Expression('is_granted("ROLE_TEACHER") or is_granted("ROLE_ADMIN") or is_granted("ROLE_STAFF") or is_granted("ROLE_STAFF-LEAD")'))]
#[RequiresFeature(Feature::AnswerCards)]
class IndexController extends AbstractController
{
    use AnswerCardControllerTrait;

    public function __construct(
        private readonly ClassBoardPrograms $programs,
        private readonly GroupBatchRepository $batches,
        private readonly TopicRepository $topics,
        private readonly AnswerCardSessionRepository $sessions,
    ) {
    }

    #[Route(path: '/answer-cards', name: 'app_answer_cards', methods: ['GET'])]
    public function index(Request $request, QuizTemplateRepository $templates, QuizFolderRepository $folders, AnswerCardQuizReader $quizReader, LibraryPickerTree $pickerTree): Response
    {
        $user = $this->currentUser();
        $programs = $this->programs->linkable($user);
        $counts = $quizReader->countsFor($user);
        // Offering a quiz no card can answer would only be a refusal one click later.
        $playable = array_values(array_filter($templates->findForTeacher($user), static fn (QuizTemplate $template): bool => ($counts[(int) $template->getId()]['playable'] ?? 0) > 0));

        return $this->render('answer_card/index.html.twig', [
            'programs' => $programs,
            'choices' => $this->choices($user, $programs),
            'selected' => $this->selected($programs, QueryValue::nullableInt($request, 'class')),
            'templates' => $playable,
            'counts' => $counts,
            'pickerTree' => $pickerTree->build(
                array_map(static fn (QuizFolder $folder): array => ['id' => (int) $folder->getId(), 'parentId' => $folder->getParent()?->getId(), 'name' => $folder->getName()], $folders->findAllFor($user)),
                array_map(static fn (QuizTemplate $template): array => [
                    'id' => (int) $template->getId(),
                    'folderId' => $template->getFolder()?->getId(),
                    'label' => $template->getName() ?? '',
                    'count' => $counts[(int) $template->getId()]['playable'],
                ], $playable),
            ),
            'running' => $this->sessions->findRunningFor($user),
            'history' => array_map(static fn (AnswerCardSession $session): array => [
                'session' => $session,
                'overall' => AnswerCardScore::overall($session->getQuestions()),
            ], $this->sessions->findEndedFor($user)),
        ]);
    }

    #[Route(path: '/answer-cards', name: 'app_answer_card_launch', methods: ['POST'])]
    public function launch(Request $request, AnswerCardLauncher $launcher, QuizTemplateRepository $templates): Response
    {
        $this->assertToken(PostValue::string($request, '_token'));
        $user = $this->currentUser();
        $program = $this->programs->find($user, PostValue::nullableInt($request, 'program'));
        if (null === $program) {
            throw $this->createNotFoundException();
        }
        $back = $this->redirectToRoute('app_answer_cards', ['class' => $program->getId()]);
        $batch = $this->findBatch($this->batches, $user, $program, PostValue::nullableInt($request, 'batch'));

        $grading = null;
        if (PostValue::bool($request, 'graded')) {
            $grading = $this->readGrading($request, $this->topics->findForTeacherInProgram($program, $user));
            if (!$grading->isValid()) {
                $this->addFlash('error', 'answerCardGradingInvalidError');

                return $back;
            }
        }
        $prepare = static fn (AnswerCardSession $session): mixed => $grading?->applyTo($session);

        try {
            if (AnswerCardMode::Quiz->value === PostValue::string($request, 'mode')) {
                $template = $templates->find(PostValue::int($request, 'template'));
                if (null === $template || $template->getTeacher() !== $user) {
                    $this->addFlash('error', 'answerCardQuizRequiredError');

                    return $back;
                }
                $session = $launcher->quiz($user, $program, $batch, $template, $prepare);
            } else {
                $session = $launcher->flash($user, $program, $batch, PostValue::string($request, 'statement'), PostValue::string($request, 'options'), $prepare);
            }
        } catch (AnswerCardLaunchException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $back;
        }

        return $this->redirectToRoute('app_answer_card_show', ['id' => $session->getId()]);
    }

    /**
     * What each class offers the form: how many answer, the lots one may read, the matières one holds.
     *
     * @param list<Program> $programs
     *
     * @return array<int, array{count: int, batches: list<array{id: int, name: string, groups: int, by: string}>, topics: list<array{id: int, name: string}>}>
     */
    private function choices(User $user, array $programs): array
    {
        $choices = [];
        foreach ($programs as $program) {
            $choices[(int) $program->getId()] = [
                'count' => $program->getStudents()->count(),
                'batches' => [],
                'topics' => array_map(static fn (Topic $topic): array => ['id' => (int) $topic->getId(), 'name' => $topic->getName()], $this->topics->findForTeacherInProgram($program, $user)),
            ];
        }
        foreach ($this->batches->findAllReadableForTeacherAndPrograms($user, $programs) as $batch) {
            $choices[(int) $batch->getProgram()->getId()]['batches'][] = $this->batchChoice($user, $batch);
        }

        return $choices;
    }

    /** @return array{id: int, name: string, groups: int, by: string} */
    private function batchChoice(User $user, GroupBatch $batch): array
    {
        return [
            'id' => (int) $batch->getId(),
            'name' => $batch->getName(),
            'groups' => \count($batch->getGroups()),
            'by' => $batch->getTeacher() === $user ? '' : (string) $batch->getTeacher()->getDisplayName(),
        ];
    }

    /** @param list<Program> $programs */
    private function selected(array $programs, ?int $id): ?int
    {
        foreach ($programs as $program) {
            if ($program->getId() === $id) {
                return $id;
            }
        }

        return [] === $programs ? null : $programs[0]->getId();
    }
}
