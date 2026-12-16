<?php

declare(strict_types=1);

namespace App\Controller\Feedback;

use App\Attribute\RequiresFeature;
use App\Entity\Feedback;
use App\Enum\Feature;
use App\Enum\FeedbackElementType;
use App\Enum\FeedbackTheme;
use App\Repository\FeedbackRepository;
use App\Repository\FeedbackResponseRepository;
use App\Security\Voter\FeedbackVoter;
use App\Service\ClassBoard\ClassBoardPrograms;
use App\Service\Feedback\FeedbackDocument;
use App\Service\Feedback\FeedbackProblem;
use App\Service\Feedback\FeedbackPublicCodes;
use App\Service\Feedback\FeedbackScreenTexts;
use App\Service\Feedback\FeedbackStarters;
use App\Service\Feedback\FeedbackWriter;
use App\Service\Feedback\InvalidFeedbackException;
use App\Service\JsonRequestPayload;
use App\Service\QueryValue;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Outils › Feedbacks: one's own feedbacks and the ones colleagues let one read, and the editor -
 * « Nouveau feedback » and the « Contenu » tab of an existing one, the same page
 * (design/validated/feedback.md §7).
 *
 * The editor sends its whole document as JSON; FeedbackWriter refuses it whole and says why, or the
 * answer is where to go next. A new feedback exists only once it is saved: starting from a starter
 * or from an older feedback fills the page, nothing more.
 */
#[IsGranted(new Expression('is_granted("ROLE_TEACHER") or is_granted("ROLE_ADMIN") or is_granted("ROLE_STAFF") or is_granted("ROLE_STAFF-LEAD")'))]
#[RequiresFeature(Feature::Feedback)]
class ListController extends AbstractController
{
    use FeedbackControllerTrait;

    public function __construct(
        private readonly FeedbackRepository $feedbacks,
        private readonly FeedbackResponseRepository $responses,
        private readonly FeedbackWriter $writer,
        private readonly FeedbackDocument $documents,
        private readonly FeedbackStarters $starters,
        private readonly FeedbackScreenTexts $screenTexts,
        private readonly ClassBoardPrograms $programs,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route(path: '/feedbacks', name: 'app_feedbacks', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->currentUser();
        $programs = $this->programs->linkable($user);

        // `?class=` narrows the list; an unknown value is the whole list - a filter never 404s.
        $filter = QueryValue::trimmed($request, 'class');
        $program = null;
        foreach ($programs as $candidate) {
            if ((string) $candidate->getId() === $filter) {
                $program = $candidate;
            }
        }

        $feedbacks = $this->feedbacks->findForList($user, $program, 'none' === $filter);
        $responses = $this->responses->countByFeedback($feedbacks);
        $elements = $this->feedbacks->countElements($feedbacks);
        $now = new \DateTimeImmutable();

        return $this->render('feedback/index.html.twig', [
            'rows' => array_map(static fn (Feedback $feedback): array => [
                'feedback' => $feedback,
                'status' => $feedback->statusAt($now),
                'mine' => $feedback->isOwnedBy($user),
                'responses' => $responses[(int) $feedback->getId()] ?? 0,
                'elements' => $elements[(int) $feedback->getId()] ?? 0,
            ], $feedbacks),
            'programs' => $programs,
            'program' => $program,
            'filter' => null !== $program ? (string) $program->getId() : ('none' === $filter ? 'none' : ''),
        ]);
    }

    #[Route(path: '/feedbacks/new', name: 'app_feedback_new', methods: ['GET'])]
    public function create(Request $request): Response
    {
        $now = new \DateTimeImmutable();
        $starter = QueryValue::trimmed($request, 'starter');
        $sourceId = QueryValue::nullableInt($request, 'from');

        if (null !== $sourceId) {
            $source = $this->findFeedback($sourceId, $this->feedbacks, FeedbackVoter::VIEW);
            $document = $this->documents->forCopy($source, $this->translator->trans('feedbackCopyName', ['%name%' => $source->getName()]));
        } else {
            $document = $this->starters->document($starter, $now) ?? $this->documents->blank($now);
        }
        $document['program'] ??= QueryValue::nullableInt($request, 'program');

        return $this->renderEditor(null, $document, $starter);
    }

    #[Route(path: '/feedbacks/new', name: 'app_feedback_create', methods: ['POST'])]
    public function store(Request $request, FeedbackPublicCodes $codes): JsonResponse
    {
        $this->assertToken($request->headers->get('X-CSRF-Token'));

        $feedback = new Feedback($this->currentUser(), $codes->draw());
        $refusal = $this->write($feedback, $request);
        if (null !== $refusal) {
            return $refusal;
        }
        $this->entityManager->persist($feedback);
        $this->entityManager->flush();
        $this->addFlash('success', 'feedbackCreatedFlashMessage');

        return $this->json(['url' => $this->generateUrl('app_feedback_share', ['id' => $feedback->getId()])]);
    }

    #[Route(path: '/feedbacks/{id}/content', name: 'app_feedback_content', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function content(int $id): Response
    {
        $feedback = $this->findFeedback($id, $this->feedbacks, FeedbackVoter::MANAGE);

        return $this->renderEditor($feedback, $this->documents->forEditor($feedback));
    }

    #[Route(path: '/feedbacks/{id}/content', name: 'app_feedback_save', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function save(int $id, Request $request): JsonResponse
    {
        $this->assertToken($request->headers->get('X-CSRF-Token'));

        $feedback = $this->findFeedback($id, $this->feedbacks, FeedbackVoter::MANAGE);
        $refusal = $this->write($feedback, $request);
        if (null !== $refusal) {
            return $refusal;
        }
        $this->entityManager->flush();
        $this->addFlash('success', 'feedbackSavedFlashMessage');

        return $this->json(['url' => $this->generateUrl('app_feedback_content', ['id' => $feedback->getId()])]);
    }

    /** Null once written; the 422 naming every problem otherwise, with nothing changed. */
    private function write(Feedback $feedback, Request $request): ?JsonResponse
    {
        try {
            $this->writer->write($feedback, JsonRequestPayload::fromRequest($request), $this->programs->linkable($this->currentUser()), $this->currentUser());
        } catch (InvalidFeedbackException $exception) {
            return $this->json(['problems' => array_map(fn (FeedbackProblem $problem): array => [
                'field' => $problem->field,
                'message' => $this->translator->trans($problem->messageKey, $problem->parameters),
            ], $exception->problems)], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return null;
    }

    /** @param array<string, mixed> $document */
    private function renderEditor(?Feedback $feedback, array $document, string $starter = ''): Response
    {
        $programs = $this->programs->linkable($this->currentUser());
        // A class one no longer teaches stays the one this feedback is filed under.
        $current = $feedback?->getProgram();
        if (null !== $current && !\in_array($current, $programs, true)) {
            $programs[] = $current;
        }

        return $this->render('feedback/editor.html.twig', [
            'feedback' => $feedback,
            'status' => $feedback?->statusAt(new \DateTimeImmutable()),
            'document' => $document,
            'frozen' => null !== $feedback && $this->writer->isFrozen($feedback),
            'programs' => $programs,
            'themeGroups' => FeedbackTheme::groupsOn(new \DateTimeImmutable()),
            'types' => FeedbackElementType::cases(),
            'starters' => null === $feedback ? $this->starters->choices() : [],
            'starter' => $starter,
            'screenTexts' => $this->screenTexts->all(),
        ]);
    }
}
