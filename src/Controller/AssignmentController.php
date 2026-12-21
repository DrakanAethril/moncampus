<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresFeature;
use App\Entity\Assignment;
use App\Entity\AssignmentAttachment;
use App\Entity\AssignmentSubmission;
use App\Entity\AudioRecording;
use App\Entity\Evaluation;
use App\Entity\FileLibraryNode;
use App\Entity\LessonSession;
use App\Entity\Option;
use App\Entity\Program;
use App\Entity\QuizInstance;
use App\Entity\Topic;
use App\Entity\User;
use App\Entity\VideoResource;
use App\Enum\AssignmentAttachmentSourceType;
use App\Enum\AssignmentAudienceType;
use App\Enum\AssignmentMissingGradeChoice;
use App\Enum\AssignmentNature;
use App\Enum\EvaluationModality;
use App\Enum\EvaluationNature;
use App\Enum\EvaluationStatus;
use App\Enum\EvaluationType;
use App\Enum\Feature;
use App\Enum\LessonLogSection;
use App\Enum\QuizMode;
use App\Form\AssignmentWizardType;
use App\Repository\AssignmentRepository;
use App\Repository\AudioRecordingRepository;
use App\Repository\FileLibraryNodeRepository;
use App\Repository\GroupBatchRepository;
use App\Repository\LessonSessionRepository;
use App\Repository\ProgramRepository;
use App\Repository\QuizInstanceRepository;
use App\Repository\TopicRepository;
use App\Repository\UserRepository;
use App\Repository\VideoResourceRepository;
use App\Security\StructureAccessChecker;
use App\Security\Voter\AssignmentVoter;
use App\Security\Voter\EvaluationVoter;
use App\Security\Voter\FileLibraryVoter;
use App\Service\AssignmentAudienceResolver;
use App\Service\AssignmentFollowUpBoard;
use App\Service\AssignmentFollowUpRow;
use App\Service\AssignmentGradeConversionSettings;
use App\Service\AssignmentNatureFields;
use App\Service\AssignmentNatureRequirements;
use App\Service\AssignmentProgressSummarizer;
use App\Service\AssignmentQuizGradeConverter;
use App\Service\AssignmentSubmissionArchiver;
use App\Service\AssignmentWizardContext;
use App\Service\FileLibraryWorkFactory;
use App\Service\FileUploadService;
use App\Service\FormValue;
use App\Service\PostValue;
use App\Service\QueryValue;
use App\Service\StagedUpload;
use App\Service\UploadIntake;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Assignments as the teacher sees them, all classes together (design_handoff_creation_travail):
 * the 2b list and the 2a creation wizard.
 *
 * Deliberately outside the /programs/{id}/… tree: a teacher works across several classes and the
 * mockup gives them a single page. It is now the only place a travail is written: the per-program
 * settings screens that used to double it (ProgramAssignmentController) were removed once it turned
 * out nothing linked to them - see App\Controller\ProgramAssignmentSubmissionController for what
 * stays on the /programs/{id} side, which is the student's own deposit.
 */
#[IsGranted(new Expression('is_granted("ROLE_TEACHER") or is_granted("ROLE_ADMIN") or is_granted("ROLE_STAFF") or is_granted("ROLE_STAFF-LEAD")'))]
#[RequiresFeature(Feature::StudentWork)]
class AssignmentController extends AbstractController
{
    private const string ATTACHMENT_UPLOAD_PREFIX = 'assignment-attachments/';

    // The states offered by the list's « Tous les états » filter (2b).
    private const string STATE_OVERDUE = 'overdue';
    private const string STATE_IMMINENT = 'imminent';
    private const string STATE_UPCOMING = 'upcoming';
    private const string STATE_HIDDEN = 'hidden';

    // « Imminent »: the deadline falls within two days. Anything beyond is simply upcoming,
    // anything past is overdue.
    private const int IMMINENT_DAYS = 2;

    public function __construct(
        private readonly StructureAccessChecker $accessChecker,
        private readonly TranslatorInterface $translator,
        private readonly AudioRecordingRepository $audioRecordingRepository,
        private readonly VideoResourceRepository $videoResourceRepository,
        private readonly AssignmentNatureRequirements $natureRequirements,
        private readonly AssignmentNatureFields $natureFields,
        private readonly FileLibraryNodeRepository $libraryNodes,
        private readonly FileLibraryWorkFactory $workFactory,
        private readonly QuizInstanceRepository $quizInstances,
    ) {
    }

    #[Route(path: '/assignments', name: 'app_assignments', methods: ['GET'])]
    public function list(Request $request, ProgramRepository $programRepository, AssignmentRepository $assignmentRepository, AssignmentAudienceResolver $audienceResolver, AssignmentProgressSummarizer $summarizer): Response
    {
        $programs = $this->teachingPrograms($programRepository);
        $now = new \DateTimeImmutable();

        // Always scoped to the author, staff and admin included: a travail belongs to whoever
        // gave it, and this screen is « mes travaux », never the class's. An administrator who
        // also teaches sees their own work here and nobody else's - what another teacher gave is
        // read from that teacher's own screens, not from this list.
        $assignments = $assignmentRepository->findForPrograms($programs, $this->currentUser());

        // Read through QueryValue, not the InputBag's own getInt(): every one of these four filters
        // offers a blank "Toutes/Tous" option, so the toolbar submits `?classe=&type=&etat=` as a
        // matter of course, and getInt() answers a 400 to the empty string rather than treating it
        // as "not provided".
        $search = QueryValue::trimmed($request, 'q');
        $programFilter = QueryValue::int($request, 'classe');
        $natureFilter = AssignmentNature::tryFrom(QueryValue::string($request, 'type'));
        $stateFilter = QueryValue::string($request, 'etat');

        $rows = [];
        foreach ($assignments as $assignment) {
            $state = $this->stateOf($assignment, $now);

            if ('' !== $search && !$this->matchesSearch($assignment, $search)) {
                continue;
            }
            if (0 !== $programFilter && $assignment->getProgram()?->getId() !== $programFilter) {
                continue;
            }
            if (null !== $natureFilter && $assignment->getNature() !== $natureFilter) {
                continue;
            }
            if ('' !== $stateFilter && $state !== $stateFilter) {
                continue;
            }

            $rows[] = [
                'assignment' => $assignment,
                'state' => $state,
                'details' => $this->audienceDetails($assignment, $audienceResolver),
            ];
        }

        return $this->render('assignment/list.html.twig', [
            'rows' => $rows,
            'progress' => $summarizer->summarize(array_column($rows, 'assignment'), $now),
            'programs' => $programs,
            'natures' => AssignmentNature::forLessonLog(),
            'states' => [self::STATE_OVERDUE, self::STATE_IMMINENT, self::STATE_UPCOMING, self::STATE_HIDDEN],
            'filters' => ['q' => $search, 'classe' => $programFilter, 'type' => null !== $natureFilter ? $natureFilter->value : '', 'etat' => $stateFilter],
        ]);
    }

    /**
     * The « Nouveau travail » wizard. A single entry point for the three mountings (full page,
     * modal, panel) and for every calling context: what changes is described by the request - the
     * class one comes from, the séance one comes from - and resolves into an
     * AssignmentWizardContext, shared by the template and the form.
     *
     * GET draws, POST publishes. Nothing is written in between: the four steps live in the page,
     * not in the database, and a server round trip only happens on publication.
     */
    #[Route(path: '/assignments/new', name: 'app_assignment_new', methods: ['GET', 'POST'])]
    public function wizard(
        Request $request,
        EntityManagerInterface $entityManager,
        ProgramRepository $programRepository,
        LessonSessionRepository $lessonSessionRepository,
        TopicRepository $topicRepository,
        UserRepository $userRepository,
        GroupBatchRepository $groupBatchRepository,
        UploadIntake $uploadIntake,
        FileUploadService $fileUploadService,
    ): Response {
        return $this->runWizard($request, null, $entityManager, $programRepository, $lessonSessionRepository, $topicRepository, $userRepository, $groupBatchRepository, $uploadIntake, $fileUploadService);
    }

    /**
     * Edit an assignment already given. The same wizard, opened on an existing assignment: it is
     * the only screen of an assignment, whether it is being created or revisited, ever since the
     * cahier de texte dropped its own modal.
     *
     * One single thing cannot be changed there: the class. Moving a published assignment from one
     * class to another would silently change who owes it, and what became of the submissions
     * already made.
     */
    #[Route(path: '/assignments/{id}/edit', name: 'app_assignment_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(
        int $id,
        Request $request,
        EntityManagerInterface $entityManager,
        AssignmentRepository $assignmentRepository,
        ProgramRepository $programRepository,
        LessonSessionRepository $lessonSessionRepository,
        TopicRepository $topicRepository,
        UserRepository $userRepository,
        GroupBatchRepository $groupBatchRepository,
        UploadIntake $uploadIntake,
        FileUploadService $fileUploadService,
    ): Response {
        $assignment = $this->findOrNotFound($id, $assignmentRepository, $programRepository);

        // A collaborative document's travail has one source for its dates, title and members: its
        // share (design/validated/collaborative-office-documents.md §7). Editing it here would set
        // them apart again.
        if (null !== $assignment->getCollaborativeDocumentShare()) {
            $this->addFlash('info', 'collabAssignmentEditedInShareMessage');

            return $this->redirectToRoute('app_collaborative_document_share_show', ['id' => $assignment->getCollaborativeDocumentShare()->getId()]);
        }

        return $this->runWizard($request, $assignment, $entityManager, $programRepository, $lessonSessionRepository, $topicRepository, $userRepository, $groupBatchRepository, $uploadIntake, $fileUploadService);
    }

    private function runWizard(
        Request $request,
        ?Assignment $existing,
        EntityManagerInterface $entityManager,
        ProgramRepository $programRepository,
        LessonSessionRepository $lessonSessionRepository,
        TopicRepository $topicRepository,
        UserRepository $userRepository,
        GroupBatchRepository $groupBatchRepository,
        UploadIntake $uploadIntake,
        FileUploadService $fileUploadService,
    ): Response {
        $isEdit = null !== $existing;
        $mode = $this->mountMode($request);

        // On edit, the only class offered is the assignment's own: the wizard keeps its step 1 -
        // the recipients WITHIN the class do stay editable - but the assignment does not change
        // class.
        $programs = $isEdit ? [$existing->getProgram()] : $this->teachingPrograms($programRepository);

        if ([] === $programs) {
            throw $this->createAccessDeniedException();
        }

        $context = $isEdit
            ? AssignmentWizardContext::forAssignment($existing, $this->returnUrlFor($existing->getLessonSession()), $mode)
            : $this->resolveContext($request, $programs, $lessonSessionRepository, $mode);
        $assignment = $existing ?? $this->prefilledAssignment($context, $programs);

        $form = $this->createForm(AssignmentWizardType::class, $assignment, [
            'programs' => $programs,
            'teacher' => $this->currentUser(),
            'teacher_topics_only' => $this->accessChecker->isStaff() ? null : $this->currentUser(),
            'visibility' => $this->visibilityOf($assignment),
            'natures' => match (true) {
                null !== $context->audioRecording => [AssignmentNature::Listening],
                null !== $context->videoResource => [AssignmentNature::Watching],
                null !== $context->quizInstance => [AssignmentNature::Quiz],
                // A video or an audio file of the library is a watching or a listening and nothing
                // else, as it is from the two tools: the grid shrinks to that one card. Any other
                // file is a support, and the whole grid stays on offer.
                null !== $context->libraryNode && AssignmentNature::ToSubmit !== $this->workFactory->natureFor($context->libraryNode) => [$this->workFactory->natureFor($context->libraryNode)],
                default => AssignmentNature::forLessonLog(),
            },
            // The « À visionner » card asks for a library video only when none is chosen yet.
            'library_videos' => null === $context->videoResource && null === $context->libraryNode && null === $assignment->getVideoResource()
                ? $this->libraryNodes->findFilesWithExtensions($this->currentUser(), FileLibraryWorkFactory::VIDEO_EXTENSIONS)
                : [],
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $this->validateNatureRequirements($form, null !== $context->libraryNode || null !== $this->pickedLibraryVideo($form));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Assignment $saved */
            $saved = $form->getData();

            $this->applyAudience($saved, $request, $userRepository);
            $this->natureFields->apply($saved);
            $this->applyVisibility($saved, $form);
            $this->removeDroppedAttachments($saved, $request, $fileUploadService);
            $this->applyAttachments($saved, $form, $uploadIntake);

            if ($isEdit) {
                $saved->setLastUpdatedBy($this->currentUser());
                $saved->setLastUpdatedDate(new \DateTimeImmutable());
            } else {
                $this->applyAutomaticAttachment($saved, $context, $topicRepository);
                $saved->setCreatedBy($this->currentUser());
                $entityManager->persist($saved);

                // The back-link, which moves the recording to the "Travail créé" status and opens its
                // statistics screen. Same on the video side.
                $context->audioRecording?->setAssignment($saved);
                $context->videoResource?->setAssignment($saved);

                if (null !== $context->libraryNode) {
                    // A video opens the Vidéos tool's back door: the resource and its file are
                    // created here, referencing the same object, so the cue-point editor and the
                    // statistics screen are reached from the work exactly as they always were.
                    //
                    // And **only** that - no attachment row beside it. A watching is done by
                    // watching, which the player measures; the same file offered again as a support
                    // is a download button that settles nothing and hands the video over whole.
                    if (AssignmentNature::Watching === $saved->getNature()) {
                        $saved->setVideoResource($this->workFactory->createVideoResource($saved, $context->libraryNode, $this->currentUser()));
                    } else {
                        // The file is a **link**: the row carries the node's own storage key plus a
                        // foreign key back to it.
                        $this->workFactory->attach($saved, $context->libraryNode);
                    }
                }
            }

            // The same back door, reached from the grid of types: « À visionner » picked there
            // names its library video in the wizard, and what is built from it is exactly what the
            // library's own « Créer un travail » builds. On an edit too - a travail turned into a
            // watching has no resource yet.
            $pickedVideo = $this->pickedLibraryVideo($form);
            if (null !== $pickedVideo && AssignmentNature::Watching === $saved->getNature() && null === $saved->getVideoResource()) {
                $saved->setVideoResource($this->workFactory->createVideoResource($saved, $pickedVideo, $this->currentUser()));
            }

            $entityManager->flush();

            $this->warnAboutQuizWindow($saved);

            // An edit, or a creation started from a séance, goes back where it came from: the
            // séance shows the assignment in its part, and that is the confirmation. The 2a
            // confirmation screen closes a creation that had no screen of origin.
            if ($isEdit || null !== $context->lessonSession) {
                $this->addFlash('success', $isEdit ? 'assignmentSavedFlashMessage' : 'assignmentPublishedFlashMessage');

                return $this->redirect($context->returnUrl);
            }

            return $this->redirectToRoute('app_assignment_published', ['id' => $saved->getId()]);
        }

        // The modal and panel mountings are a fragment: they carry neither header nor stylesheet,
        // and only make sense loaded into the Turbo frame of an already displayed screen. Opened
        // directly, the same address renders the full page - a shared or reopened address must not
        // yield a bare screen.
        $embedded = $context->isEmbedded() && $request->headers->has('Turbo-Frame');

        return $this->render($embedded ? 'assignment/_wizard_embedded.html.twig' : 'assignment/new.html.twig', [
            'form' => $form,
            'context' => $context,
            'isEdit' => $isEdit,
            'assignment' => $isEdit ? $existing : null,
            // The form posts to ITS own address and not to the page's: mounted in a Turbo frame, an
            // empty action would target the screen hosting it.
            'wizardAction' => $request->getRequestUri(),
            'programs' => $programs,
            'presets' => $this->dueDatePresets($context),
            'studentsByProgram' => $this->studentsByProgram($programs),
            'groupBatchMembers' => $this->groupBatchMembers($programs, $groupBatchRepository),
        ]);
    }

    /**
     * A quiz's own window and the travail's échéance are two settings, and nothing keeps them in
     * step: a quiz that closes first leaves the work standing on the student's list with no way to
     * answer it. Said once, at the moment the pair is decided, and never as an error - a teacher may
     * well want the quiz shut before the work is due.
     *
     * The reverse case is silent on purpose: a quiz still open after the deadline takes nothing away.
     */
    private function warnAboutQuizWindow(Assignment $assignment): void
    {
        $closesAt = $assignment->getQuizInstance()?->getClosesAt();

        if (null !== $closesAt && $closesAt < $assignment->getDueDate()) {
            $this->addFlash('warning', 'assignmentQuizClosesBeforeDueDateFlashMessage');
        }
    }

    /** The publication confirmation screen - a page in its own right, reached by redirect. */
    #[Route(path: '/assignments/{id}/published', name: 'app_assignment_published', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function published(int $id, AssignmentRepository $assignmentRepository, ProgramRepository $programRepository, AssignmentAudienceResolver $audienceResolver): Response
    {
        $assignment = $this->findOrNotFound($id, $assignmentRepository, $programRepository);

        return $this->render('assignment/published.html.twig', [
            'assignment' => $assignment,
            'details' => $this->audienceDetails($assignment, $audienceResolver),
        ]);
    }

    /**
     * « Consulter »: the follow-up of an assignment's submissions. The full screen (reminders,
     * corrections) is outside this handoff's scope - what is laid down here is the navigation and
     * the state of the submissions, student by student.
     */
    #[Route(path: '/assignments/{id}', name: 'app_assignment_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(int $id, AssignmentRepository $assignmentRepository, ProgramRepository $programRepository, TopicRepository $topicRepository, AssignmentAudienceResolver $audienceResolver, AssignmentProgressSummarizer $summarizer, AssignmentFollowUpBoard $followUpBoard): Response
    {
        $assignment = $this->findOrNotFound($id, $assignmentRepository, $programRepository);

        $audience = $audienceResolver->resolveAudience($assignment);
        usort($audience, static fn (User $a, User $b): int => ($a->getDisplayName() ?? $a->getUsername()) <=> ($b->getDisplayName() ?? $b->getUsername()));

        $rows = $followUpBoard->rows($assignment, $audience);
        $conversionTopics = $this->conversionTopics($assignment, $topicRepository);
        $conversionEvaluation = $this->activeGradebookEvaluation($assignment);

        // Not the deposits: whatever this nature accepts as proof. Six natures out of eleven never
        // produce a deposit, and reading only those is what made this table announce « Non rendu »
        // to a whole class under a progress line saying they had answered.
        return $this->render('assignment/show.html.twig', [
            'assignment' => $assignment,
            'rows' => $rows,
            // « Télécharger tous les dépôts » is offered on what there is to download, not on the
            // nature: a travail à rendre nobody has answered yet would hand over an empty archive.
            'depositCount' => array_sum(array_map(
                static fn (AssignmentFollowUpRow $row): int => array_sum(array_map(
                    static fn (AssignmentSubmission $submission): int => $submission->getFiles()->count(),
                    $row->submissions,
                )),
                $rows,
            )),
            'details' => $this->audienceDetails($assignment, $audienceResolver),
            'progress' => $summarizer->summarize([$assignment])[$assignment->getId()] ?? null,
            // « Convertir en note »: offered only where there is both something to convert (a quiz,
            // the one thing a travail carries that already holds a number) and a carnet to file it
            // in - a matière whose titulaire is the reader, which is exactly what
            // App\Security\Voter\EvaluationVoter::MANAGE asks and the reason staff never see the
            // button.
            'canConvertToGrade' => $assignment->feedsGradebookFromQuiz() && [] !== $conversionTopics,
            'conversionTopics' => $conversionTopics,
            'conversionEvaluation' => $conversionEvaluation,
            'conversionDefaults' => [] === $conversionTopics
                ? null
                : $this->conversionDefaults($assignment, $rows, $conversionTopics[0], $conversionEvaluation),
        ]);
    }

    /**
     * « Supprimer » on a row of the list, and the only deletion of a travail there is.
     *
     * It is **soft** (App\Entity\Assignment::delete()): a travail holds the students' own
     * productions - deposits, quiz attempts, listenings - and a teacher tidying their list must
     * never be what takes a class's work away. The row keeps its place in the database, stamped
     * with who deleted it and when; every screen stops naming it, on both sides at once.
     *
     * Who may do it is AssignmentVoter::MANAGE, which findOrNotFound() already asks: the author
     * and nobody else, staff and administrators included.
     */
    #[Route(path: '/assignments/{id}/delete', name: 'app_assignment_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(int $id, Request $request, EntityManagerInterface $entityManager, AssignmentRepository $assignmentRepository, ProgramRepository $programRepository): Response
    {
        $assignment = $this->findOrNotFound($id, $assignmentRepository, $programRepository);

        if (!$this->isCsrfTokenValid('assignment_delete', PostValue::string($request, '_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $assignment->delete($this->currentUser());
        $entityManager->flush();

        $this->addFlash('success', 'assignmentDeletedFlashMessage');

        return $this->redirectToRoute('app_assignments');
    }

    /**
     * « Télécharger tous les dépôts (.zip) » - one folder per student, holding what they handed in.
     *
     * Offered on a travail à rendre alone: it is the only nature that produces files. The reading is
     * App\Service\AssignmentFollowUpBoard's, the very rows the table above prints, so the archive
     * and the screen cannot disagree about who deposited what.
     */
    #[Route(path: '/assignments/{id}/submissions.zip', name: 'app_assignment_submissions_archive', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function submissionsArchive(
        int $id,
        AssignmentRepository $assignmentRepository,
        ProgramRepository $programRepository,
        AssignmentAudienceResolver $audienceResolver,
        AssignmentFollowUpBoard $followUpBoard,
        AssignmentSubmissionArchiver $archiver,
    ): Response {
        $assignment = $this->findOrNotFound($id, $assignmentRepository, $programRepository);

        if (!$assignment->expectsSubmission()) {
            throw $this->createNotFoundException();
        }

        $audience = $audienceResolver->resolveAudience($assignment);
        usort($audience, static fn (User $a, User $b): int => ($a->getDisplayName() ?? $a->getUsername()) <=> ($b->getDisplayName() ?? $b->getUsername()));

        return $archiver->respond($assignment, $followUpBoard->rows($assignment, $audience));
    }

    /**
     * « Convertir en note »: the quiz's marks written into the carnet de notes, one evaluation for
     * the whole travail.
     *
     * Everything the modal answers is read here and handed to App\Service\AssignmentQuizGradeConverter;
     * which attempt makes the mark is not among them - the rows below are the follow-up board's own,
     * so the carnet receives the very number the table above it prints.
     */
    #[Route(path: '/assignments/{id}/gradebook', name: 'app_assignment_gradebook_convert', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function convertToGrade(
        int $id,
        Request $request,
        AssignmentRepository $assignmentRepository,
        ProgramRepository $programRepository,
        TopicRepository $topicRepository,
        AssignmentAudienceResolver $audienceResolver,
        AssignmentFollowUpBoard $followUpBoard,
        AssignmentQuizGradeConverter $converter,
    ): Response {
        $assignment = $this->findOrNotFound($id, $assignmentRepository, $programRepository);
        $this->assertConversionCsrf($request);

        // A travail with nothing to convert has no such gesture at all - the button is absent, so
        // the route answers as if it did not exist rather than explaining itself.
        if (!$assignment->feedsGradebookFromQuiz()) {
            throw $this->createNotFoundException();
        }

        $redirect = $this->redirectToRoute('app_assignment_show', ['id' => $assignment->getId()]);
        $topics = $this->conversionTopics($assignment, $topicRepository);
        $topicId = PostValue::int($request, 'topic');
        $topic = null;

        foreach ($topics as $candidate) {
            if ($candidate->getId() === $topicId) {
                $topic = $candidate;
            }
        }

        // The matière carries the whole permission: EvaluationVoter::MANAGE opens to the Topic's own
        // titulaire and to nobody else, staff included, so a matière absent from this list is a
        // carnet this teacher does not hold.
        if (null === $topic) {
            $this->addFlash('error', 'assignmentGradeConversionTopicRequiredFlashMessage');

            return $redirect;
        }

        // An evaluation already linked belongs to whoever holds its matière; a travail passed from
        // hand to hand must never let a colleague rewrite it.
        $existing = $this->activeGradebookEvaluation($assignment);
        if (null !== $existing) {
            $this->denyAccessUnlessGranted(EvaluationVoter::MANAGE, $existing);
        }

        $audience = $audienceResolver->resolveAudience($assignment);
        usort($audience, static fn (User $a, User $b): int => ($a->getDisplayName() ?? $a->getUsername()) <=> ($b->getDisplayName() ?? $b->getUsername()));
        $rows = $followUpBoard->rows($assignment, $audience);

        $scale = PostValue::float($request, 'scale', 20.0);
        $name = PostValue::trimmed($request, 'name');
        $date = $this->conversionDate($request, 'date') ?? $assignment->getDueDate();

        if ('' === $name || $scale < 1.0 || null === $date) {
            $this->addFlash('error', 'assignmentGradeConversionInvalidFlashMessage');

            return $redirect;
        }

        $missingChoices = $this->missingChoices($request);

        // Nothing is written while a single student is unaccounted for: the modal asks about each of
        // them by name precisely because none of the three answers is a sane default.
        if (!$converter->plan($rows, $scale, $missingChoices)->isComplete()) {
            $this->addFlash('error', 'assignmentGradeConversionMissingChoicesFlashMessage');

            return $redirect;
        }

        $settings = new AssignmentGradeConversionSettings(
            $topic,
            $name,
            $date,
            EvaluationType::tryFrom(PostValue::string($request, 'type')) ?? EvaluationType::Written,
            EvaluationNature::tryFrom(PostValue::string($request, 'nature')),
            EvaluationModality::tryFrom(PostValue::string($request, 'modality')) ?? EvaluationModality::Individual,
            EvaluationStatus::tryFrom(PostValue::string($request, 'status')) ?? EvaluationStatus::Planned,
            $scale,
            max(0.5, PostValue::float($request, 'coefficient', 1.0)),
            PostValue::bool($request, 'countsOutOf20'),
            PostValue::bool($request, 'hasScheduledVisibility') ? $this->conversionDate($request, 'visibleAt') : null,
        );

        $wasLinked = null !== $existing;
        $evaluation = $converter->convert($assignment, $rows, $settings, $missingChoices, $this->currentUser());

        $this->addFlash('success', $wasLinked ? 'assignmentGradeConversionUpdatedFlashMessage' : 'assignmentGradeConversionCreatedFlashMessage');

        return $this->redirectToRoute('app_program_gradebook', ['id' => $assignment->getProgram()->getId(), 'topic' => $evaluation->getTopic()?->getId()]);
    }

    /**
     * The values « Convertir en note » opens on - the same object the modal will send back.
     *
     * A travail already converted opens on its evaluation as it stands, so a second pass is a
     * correction of what is there rather than a fresh guess; an unconverted one opens on what the
     * travail itself knows: its title, its échéance, its matière, and the carnet's own D+1
     * visibility convention - time enough to look the marks over before the class sees them.
     *
     * @param list<AssignmentFollowUpRow> $rows
     */
    private function conversionDefaults(Assignment $assignment, array $rows, Topic $topic, ?Evaluation $evaluation): AssignmentGradeConversionSettings
    {
        if (null !== $evaluation) {
            return new AssignmentGradeConversionSettings(
                $evaluation->getTopic() ?? $topic,
                $evaluation->getName(),
                $evaluation->getDate() ?? $assignment->getDueDate() ?? new \DateTimeImmutable(),
                $evaluation->getType(),
                $evaluation->getNature(),
                $evaluation->getModality(),
                $evaluation->getStatus(),
                $evaluation->getScale(),
                $evaluation->getCoefficient(),
                $evaluation->countsOutOf20(),
                $evaluation->getVisibleAt(),
            );
        }

        return new AssignmentGradeConversionSettings(
            $assignment->getTopic() ?? $topic,
            (string) $assignment->getTitle(),
            $assignment->getDueDate() ?? new \DateTimeImmutable(),
            EvaluationType::Written,
            null,
            // A travail handed in by group is marked once for the whole group, which is exactly what
            // EvaluationModality::Group means in the carnet - the same reading
            // App\Service\AssignmentGradebookLinker makes for a dépôt.
            AssignmentAudienceType::GroupBatch === $assignment->getAudienceType() ? EvaluationModality::Group : EvaluationModality::Individual,
            EvaluationStatus::Planned,
            $this->defaultConversionScale($assignment, $rows),
            1.0,
            true,
            new \DateTimeImmutable('+24 hours'),
        );
    }

    /**
     * The matières this travail could be filed under, from the reader's own carnet.
     *
     * A travail already attached to a matière offers that one alone - and offers nothing at all when
     * its titulaire is somebody else. A travail attached to none (Assignment::$topic is never asked
     * for, only deduced from the séance it came from) offers every matière the reader holds in this
     * class, which is what the modal asks about.
     *
     * @return list<Topic>
     */
    private function conversionTopics(Assignment $assignment, TopicRepository $topicRepository): array
    {
        $own = $topicRepository->findForTeacherInProgram($assignment->getProgram(), $this->currentUser());
        $topic = $assignment->getTopic();

        if (null === $topic) {
            return $own;
        }

        return array_values(array_filter($own, static fn (Topic $candidate): bool => $candidate->getId() === $topic->getId()));
    }

    /**
     * The barème the modal opens on: the quiz's own total when every retained attempt agrees on it.
     *
     * They only disagree where « mêmes questions pour tous » is open and a question was weighted -
     * two draws then add up to different totals, and no single number is the quiz's. The instance's
     * question count is used as the opening figure there, the field staying the teacher's to set:
     * each mark is a rule of three against the attempt's own total, so any barème is honest.
     *
     * @param list<AssignmentFollowUpRow> $rows
     */
    private function defaultConversionScale(Assignment $assignment, array $rows): float
    {
        $totals = [];

        foreach ($rows as $row) {
            $total = $row->getPointsAvailable();
            if (null !== $total && $total > 0) {
                $totals[$total] = true;
            }
        }

        if (1 === \count($totals)) {
            return (float) array_key_first($totals);
        }

        return (float) ($assignment->getQuizInstance()?->getQuestionCount() ?? 20);
    }

    /** The linked evaluation, unless the teacher has since taken it out of the carnet. */
    private function activeGradebookEvaluation(Assignment $assignment): ?Evaluation
    {
        $evaluation = $assignment->getGradebookEvaluation();

        return null !== $evaluation && null === $evaluation->getInactiveDate() ? $evaluation : null;
    }

    /**
     * What the teacher answered for each student who did not sit the quiz, read off `missing[<id>]`.
     *
     * Anything unreadable is dropped rather than defaulted: a student whose answer did not arrive
     * must come back as unresolved, so the conversion refuses instead of inventing a zero for them.
     *
     * @return array<int, AssignmentMissingGradeChoice>
     */
    private function missingChoices(Request $request): array
    {
        $choices = [];

        foreach (PostValue::all($request, 'missing') as $studentId => $raw) {
            $choice = \is_scalar($raw) ? AssignmentMissingGradeChoice::tryFrom((string) $raw) : null;

            if (is_numeric($studentId) && null !== $choice) {
                $choices[(int) $studentId] = $choice;
            }
        }

        return $choices;
    }

    /** A `datetime-local` / `date` field, absent or unparseable meaning « nothing given ». */
    private function conversionDate(Request $request, string $key): ?\DateTimeImmutable
    {
        $raw = PostValue::trimmed($request, $key);

        if ('' === $raw) {
            return null;
        }

        try {
            return new \DateTimeImmutable($raw);
        } catch (\Exception) {
            return null;
        }
    }

    private function assertConversionCsrf(Request $request): void
    {
        if (!$this->isCsrfTokenValid('assignment_gradebook_convert', PostValue::string($request, '_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    /**
     * The classes the user may give work to: the ones they teach, or every one they can see for
     * staff. Assignment management is switched off program by program, and a program that has
     * closed it appears nowhere here.
     *
     * @return list<Program>
     */
    private function teachingPrograms(ProgramRepository $repository): array
    {
        $viewer = $this->currentUser();
        $programs = $this->accessChecker->isStaff()
            ? $repository->findActiveForNav($viewer)
            : $repository->findAllForTeacher($viewer);

        return array_values(array_filter($programs, static fn (Program $program): bool => $program->isAssignmentManagementEnabled()));
    }

    private function mountMode(Request $request): string
    {
        $embed = QueryValue::string($request, 'embed');

        return \in_array($embed, [AssignmentWizardContext::MODE_MODAL, AssignmentWizardContext::MODE_PANEL], true)
            ? $embed
            : AssignmentWizardContext::MODE_PAGE;
    }

    /**
     * Where « Annuler » and saving lead back to: the séance when the assignment hangs off one, the
     * assignment list otherwise. One always returns to the screen this assignment was spoken of on.
     */
    private function returnUrlFor(?LessonSession $session): string
    {
        return null !== $session
            ? $this->generateUrl('app_program_timetable_session_log', ['id' => $session->getProgram()->getId(), 'sessionId' => $session->getId()])
            : $this->generateUrl('app_assignments');
    }

    /** @param list<Program> $programs */
    private function resolveContext(Request $request, array $programs, LessonSessionRepository $lessonSessionRepository, string $mode): AssignmentWizardContext
    {
        $sessionId = QueryValue::int($request, 'seance');
        if (0 !== $sessionId) {
            $session = $lessonSessionRepository->find($sessionId);

            // The attachment is never asked for: it comes from the entry point. That entry point
            // still has to be a séance of a class one teaches.
            if ($session instanceof LessonSession && $this->isAmong($session->getProgram(), $programs)) {
                return AssignmentWizardContext::forLessonSession(
                    $session,
                    LessonLogSection::tryFrom(QueryValue::string($request, 'temps')) ?? LessonLogSection::After,
                    $this->returnUrlFor($session),
                    $mode,
                );
            }
        }

        // From an audio recording: the class, the options and the nature all follow from it, and
        // "Annuler" goes back to the recording rather than to the list.
        $recordingId = QueryValue::int($request, 'recording');
        if (0 !== $recordingId) {
            $recording = $this->audioRecordingRepository->find($recordingId);

            if ($recording instanceof AudioRecording && $this->isAmong($recording->getProgram(), $programs)) {
                return AssignmentWizardContext::forAudioRecording(
                    $recording,
                    $this->generateUrl('app_audio_recording_files', ['recordingId' => $recording->getId()]),
                    $mode,
                );
            }
        }

        // From a video resource, the counterpart of the recording just above.
        $videoId = QueryValue::int($request, 'video');
        if (0 !== $videoId) {
            $resource = $this->videoResourceRepository->find($videoId);

            if ($resource instanceof VideoResource && $this->isAmong($resource->getProgram(), $programs)) {
                return AssignmentWizardContext::forVideoResource(
                    $resource,
                    $this->generateUrl('app_video_resource_files', ['resourceId' => $resource->getId()]),
                    $mode,
                );
            }
        }

        // From a quiz already launched, « Convertir en note » on its results screen: the marks are
        // written into the carnet from a travail, so the quiz needs one before it can be converted.
        // As above, the id in the query string decides nothing - the instance still has to belong to
        // a class one teaches.
        $quizInstanceId = QueryValue::int($request, 'quiz');
        if (0 !== $quizInstanceId) {
            $instance = $this->quizInstances->find($quizInstanceId);

            // A concours live is run together at the appointed time; it is not given out to do, and
            // AssignmentWizardType leaves it out of « Quiz relié » for that reason. Accepting it here
            // would open the wizard on a quiz its own field refuses.
            if ($instance instanceof QuizInstance && QuizMode::Live !== $instance->getMode() && $this->isAmong($instance->getProgram(), $programs)) {
                return AssignmentWizardContext::forQuizInstance(
                    $instance,
                    $this->generateUrl('app_program_quiz_show', ['id' => $instance->getProgram()?->getId(), 'instanceId' => $instance->getId()]),
                    $mode,
                );
            }
        }

        // From a file of the teacher's own library. The Voter is what makes "their own" true: a node
        // id in a query string is not a permission.
        $libraryNodeId = QueryValue::int($request, 'libraryNode');
        if (0 !== $libraryNodeId) {
            $node = $this->libraryNodes->find($libraryNodeId);

            if ($node instanceof FileLibraryNode && $node->isFile() && !$node->isDeleted() && $this->isGranted(FileLibraryVoter::LINK, $node)) {
                return AssignmentWizardContext::forLibraryNode(
                    $node,
                    $this->generateUrl('app_file_library'),
                    $mode,
                );
            }
        }

        $listUrl = $this->generateUrl('app_assignments');
        $programId = QueryValue::int($request, 'classe');
        foreach ($programs as $program) {
            if ($program->getId() === $programId) {
                return AssignmentWizardContext::forProgram($program, $listUrl, $mode);
            }
        }

        return AssignmentWizardContext::generic($listUrl, $mode);
    }

    /** The three « Visibilité pour les étudiants » cards are read off the single stored date. */
    private function visibilityOf(Assignment $assignment): string
    {
        return match (true) {
            null === $assignment->getVisibleAt() => AssignmentWizardType::VISIBILITY_HIDDEN,
            $assignment->getVisibleAt() > new \DateTimeImmutable() => AssignmentWizardType::VISIBILITY_SCHEDULED,
            default => AssignmentWizardType::VISIBILITY_NOW,
        };
    }

    /**
     * The supports detached on edit. Ticked on screen, they only go on saving - nothing is written
     * before, on edit as on creation - and the stored file leaves with its row, failing which it
     * would be left alone on S3.
     */
    private function removeDroppedAttachments(Assignment $assignment, Request $request, FileUploadService $fileUploadService): void
    {
        $droppedIds = array_map('intval', PostValue::all($request, 'removed_attachments'));

        foreach ($assignment->getAttachments()->toArray() as $attachment) {
            if (!\in_array($attachment->getId(), $droppedIds, true)) {
                continue;
            }

            if (null !== $attachment->getStorageKey()) {
                $fileUploadService->delete($attachment->getStorageKey());
            }

            $assignment->getAttachments()->removeElement($attachment);
        }
    }

    /**
     * The assignment as it stands when the wizard opens: what the entry point already knows.
     * Nothing is persisted - this is a form object, not a draft.
     *
     * @param list<Program> $programs
     */
    private function prefilledAssignment(AssignmentWizardContext $context, array $programs): Assignment
    {
        $assignment = new Assignment($context->program ?? $programs[0]);

        // With no known class, step 1 must open empty and block - the first class of the list is
        // only there to give the object a carrier.
        if (null === $context->program) {
            $assignment->setProgram(null);
        }

        $assignment->setAudienceType($context->audienceType);

        // An assignment born of a recording is a listening and nothing else, one born of a video is
        // a watching and nothing else: the nature is not offered (see AssignmentWizardType, which
        // then holds only that one) and the media's name makes a far more useful title than an empty
        // field.
        $assignment->setNature(match (true) {
            null !== $context->audioRecording => AssignmentNature::Listening,
            null !== $context->videoResource => AssignmentNature::Watching,
            // Born of a quiz already launched, a travail is that quiz and nothing else.
            null !== $context->quizInstance => AssignmentNature::Quiz,
            // A file of the library says what kind of work it is: a video is a watching, an audio
            // file a listening, anything else a to-submit.
            null !== $context->libraryNode => $this->workFactory->natureFor($context->libraryNode),
            default => AssignmentNature::ToSubmit,
        });
        $assignment->setAudioRecording($context->audioRecording);
        $assignment->setVideoResource($context->videoResource);
        $assignment->setQuizInstance($context->quizInstance);
        $assignment->setTitle(
            $context->audioRecording?->getName()
            ?? $context->videoResource?->getName()
            ?? $context->quizInstance?->getName()
            // The file's name without its extension, which is what the teacher would have typed.
            ?? (null === $context->libraryNode ? null : $this->workFactory->titleFor($context->libraryNode)),
        );
        $assignment->setDueDate($this->defaultDueDate($context));
        $assignment->setLessonSession($context->lessonSession);
        $assignment->setLessonLogSection($context->lessonLogSection);
        $assignment->setTopic($context->topic);

        foreach ($context->options as $option) {
            $assignment->addOption($option);
        }

        return $assignment;
    }

    // The mockup's « Prochaine séance »: the following week at the séance's time when coming from a
    // lesson, tomorrow morning otherwise.
    private function defaultDueDate(AssignmentWizardContext $context): \DateTimeImmutable
    {
        $start = $context->lessonSession?->getStartAt();

        return null !== $start
            ? $start->modify('+7 days')
            : (new \DateTimeImmutable('tomorrow'))->setTime(8, 0);
    }

    /**
     * The two deadline shortcuts of step 4 - « Prochaine séance » and « Fin de semaine ». They are
     * computed here, where the originating séance is known; the screen only offers them.
     *
     * @return array{next: \DateTimeImmutable, week: \DateTimeImmutable}
     */
    private function dueDatePresets(AssignmentWizardContext $context): array
    {
        return [
            'next' => $this->defaultDueDate($context),
            'week' => (new \DateTimeImmutable('next friday'))->setTime(17, 0),
        ];
    }

    /**
     * The recipients named one by one, ticked in the step 1 list: raw checkboxes read straight off
     * the request rather than a form field, the list depending on the class chosen in the same
     * screen. This is the convention the rest of the app points at for the same problem - see
     * App\Form\MessageComposeType and App\Form\QuizQuestionType.
     */
    private function applyAudience(Assignment $assignment, Request $request, UserRepository $userRepository): void
    {
        $program = $assignment->getProgram();

        // An option ticked for another class has no business here: the screen hides them, the
        // server strips them.
        foreach ($assignment->getOptions()->toArray() as $option) {
            if (AssignmentAudienceType::Option !== $assignment->getAudienceType() || !$this->optionBelongsTo($option, $program)) {
                $assignment->removeOption($option);
            }
        }

        foreach ($assignment->getManualRecipients()->toArray() as $recipient) {
            $assignment->removeManualRecipient($recipient);
        }

        if (AssignmentAudienceType::Manual === $assignment->getAudienceType() && null !== $program) {
            $submittedIds = array_map('intval', PostValue::all($request, 'manual_recipients'));
            foreach ($userRepository->findByIdsForProgram($program, $submittedIds) as $student) {
                $assignment->addManualRecipient($student);
            }
        }

        if (AssignmentAudienceType::GroupBatch !== $assignment->getAudienceType() || $assignment->getGroupBatch()?->getProgram()->getId() !== $program?->getId()) {
            $assignment->setGroupBatch(null);
        }
    }

    /** The three « Visibilité pour les étudiants » cards fold into a single date. */
    private function applyVisibility(Assignment $assignment, \Symfony\Component\Form\FormInterface $form): void
    {
        $assignment->setVisibleAt(match ($form->get('visibility')->getData()) {
            AssignmentWizardType::VISIBILITY_NOW => new \DateTimeImmutable(),
            AssignmentWizardType::VISIBILITY_SCHEDULED => $form->get('visibleAt')->getData() ?? new \DateTimeImmutable(),
            default => null,
        });
    }

    /**
     * The supports travel with the form and only become rows here: the assignment did not exist
     * before, so there was nothing to attach them to.
     */
    private function applyAttachments(Assignment $assignment, \Symfony\Component\Form\FormInterface $form, UploadIntake $uploadIntake): void
    {
        /** @var list<StagedUpload|FileLibraryNode> $files */
        $files = $form->get('attachmentFiles')->getData() ?? [];

        foreach ($files as $file) {
            $extension = UploadIntake::extension($file);
            $key = $uploadIntake->store(
                $file,
                self::ATTACHMENT_UPLOAD_PREFIX,
                sprintf('%d-%s.%s', time(), bin2hex(random_bytes(4)), $extension),
            );

            $node = UploadIntake::libraryNodeOf($file);
            // Library or Upload: the row reads the same either way - it carries its own storage key -
            // and what the third case adds is *where it came from*, which is what the usage panel and
            // the deletion modal both need to know.
            (new AssignmentAttachment($assignment, UploadIntake::originalName($file), null === $node ? AssignmentAttachmentSourceType::Upload : AssignmentAttachmentSourceType::Library))
                ->setStorageKey($key)
                ->setLibraryNode($node);
        }

        foreach (preg_split('/\R/', FormValue::string($form, 'attachmentLinks')) ?: [] as $line) {
            $url = trim($line);

            if ('' === $url) {
                continue;
            }

            (new AssignmentAttachment($assignment, $url, AssignmentAttachmentSourceType::Link))->setUrl($url);
        }
    }

    /**
     * The automatic attachment, never asked for: the séance and its part when coming from the
     * cahier de texte, and the matière - the séance's own, or the single matière the teacher covers
     * in the chosen class. Several possible matières and no séance: nothing is invented, the
     * assignment will be read with no matière mentioned.
     */
    private function applyAutomaticAttachment(Assignment $assignment, AssignmentWizardContext $context, TopicRepository $topicRepository): void
    {
        $assignment->setLessonSession($context->lessonSession);
        $assignment->setLessonLogSection($context->lessonLogSection);

        if (null !== $context->lessonSession?->getTopic()) {
            $assignment->setTopic($context->lessonSession->getTopic());

            return;
        }

        $program = $assignment->getProgram();
        $topics = null === $program ? [] : $topicRepository->findForTeacherInProgram($program, $this->currentUser());

        $assignment->setTopic(1 === \count($topics) ? $topics[0] : null);
    }

    /**
     * The only two rules the type imposes: a quiz to run for a Quiz assignment, an evaluation to
     * estimate for a self-assessment. Without them the student would have nothing to open. They are
     * checked here and not in the form type, which does not see the other fields at the time it is
     * built.
     */
    private function validateNatureRequirements(\Symfony\Component\Form\FormInterface $form, bool $videoChosen): void
    {
        /** @var Assignment $assignment */
        $assignment = $form->getData();

        foreach ($this->natureRequirements->missing($assignment, $videoChosen) as $field => $message) {
            $form->get($field)->addError(new \Symfony\Component\Form\FormError($this->translator->trans($message)));
        }
    }

    /** The library video named by the « À visionner » card, when the wizard offered to pick one. */
    private function pickedLibraryVideo(\Symfony\Component\Form\FormInterface $form): ?FileLibraryNode
    {
        $picked = $form->has('libraryVideo') ? $form->get('libraryVideo')->getData() : null;

        return $picked instanceof FileLibraryNode ? $picked : null;
    }

    /**
     * The sub-line of an assignment in the list: what tells it apart from another of the same type
     * - who it targets, and what is particular about it.
     *
     * @return array{audience: string, particularities: list<string>}
     */
    private function audienceDetails(Assignment $assignment, AssignmentAudienceResolver $audienceResolver): array
    {
        $audience = match ($assignment->getAudienceType()) {
            AssignmentAudienceType::Option => implode(', ', array_map(
                static fn (Option $option): string => $option->getName(),
                $assignment->getOptions()->toArray(),
            )),
            AssignmentAudienceType::Manual => $this->translator->trans('assignmentAudienceSelectedStudentsLabel', ['%count%' => \count($assignment->getManualRecipients())]),
            AssignmentAudienceType::GroupBatch => $this->translator->trans('assignmentAudienceGroupBatchLabel', ['%name%' => $assignment->getGroupBatch()?->getName() ?? '']),
            default => $this->translator->trans('assignmentAudienceWholeClassLabel'),
        };

        $particularities = [];

        if ($assignment->hasMultipleDueDates()) {
            $particularities[] = $this->translator->trans('assignmentParticularityMultipleDueDatesLabel', ['%count%' => \count($assignment->getExpectedProductions())]);
        }

        if (AssignmentAudienceType::GroupBatch === $assignment->getAudienceType()) {
            $particularities[] = $this->translator->trans('assignmentParticularityGroupSubmissionLabel');
        }

        if (!$assignment->isMandatory()) {
            $particularities[] = $this->translator->trans('assignmentParticularityOptionalLabel');
        }

        return ['audience' => $audience, 'particularities' => $particularities];
    }

    // The state of an assignment as the Échéance column gives it to read: hidden, overdue, imminent
    // or upcoming - in that order, a hidden assignment having no deadline that still counts.
    private function stateOf(Assignment $assignment, \DateTimeImmutable $now): string
    {
        return match (true) {
            !$assignment->isVisibleFor($now) => self::STATE_HIDDEN,
            $assignment->getDueDate() < $now => self::STATE_OVERDUE,
            $assignment->getDueDate() <= $now->modify(sprintf('+%d days', self::IMMINENT_DAYS)) => self::STATE_IMMINENT,
            default => self::STATE_UPCOMING,
        };
    }

    private function matchesSearch(Assignment $assignment, string $search): bool
    {
        $haystack = mb_strtolower(implode(' ', [
            (string) $assignment->getTitle(),
            $assignment->getTopic()?->getName() ?? '',
            $assignment->getProgram()?->getDisplayShortName() ?? '',
        ]));

        return str_contains($haystack, mb_strtolower($search));
    }

    /**
     * The students of each candidate class, for the tick list of step 1 - every class at once, the
     * screen only displaying the chosen one.
     *
     * @param list<Program> $programs
     *
     * @return array<int, list<User>>
     */
    private function studentsByProgram(array $programs): array
    {
        $byProgram = [];

        foreach ($programs as $program) {
            $students = $program->getStudents()->toArray();
            usort($students, static fn (User $a, User $b): int => ($a->getDisplayName() ?? $a->getUsername()) <=> ($b->getDisplayName() ?? $b->getUsername()));
            $byProgram[(int) $program->getId()] = $students;
        }

        return $byProgram;
    }

    /**
     * The make-up of the teacher's group batches, ready to display as summary chips (step 1,
     * « Par groupes » targeting). The batch's frozen identifiers are cross-checked against today's
     * class: a student who has left since no longer appears in their group.
     *
     * @param list<Program> $programs
     *
     * @return array<int, list<list<string>>> batch identifier => groups => member names
     */
    private function groupBatchMembers(array $programs, GroupBatchRepository $groupBatchRepository): array
    {
        $namesById = [];
        foreach ($this->studentsByProgram($programs) as $students) {
            foreach ($students as $student) {
                $namesById[(int) $student->getId()] = $student->getDisplayName() ?? $student->getUsername();
            }
        }

        $members = [];
        foreach ($groupBatchRepository->findAllForTeacherAndPrograms($this->currentUser(), $programs) as $batch) {
            $members[(int) $batch->getId()] = array_map(
                static fn (array $ids): array => array_values(array_filter(array_map(
                    static fn (int $id): ?string => $namesById[$id] ?? null,
                    $ids,
                ))),
                $batch->getGroups(),
            );
        }

        return $members;
    }

    /** @param list<Program> $programs */
    private function isAmong(?Program $program, array $programs): bool
    {
        foreach ($programs as $candidate) {
            if ($candidate->getId() === $program?->getId()) {
                return true;
            }
        }

        return false;
    }

    private function optionBelongsTo(Option $option, ?Program $program): bool
    {
        foreach ($option->getPrograms() as $candidate) {
            if ($candidate->getId() === $program?->getId()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The assignment behind an /assignments/{id} URL, or a 404. Two conditions, both of them
     * silent: the class must be one the user teaches, and the travail must be one they gave
     * themselves (AssignmentVoter::MANAGE). A colleague's travail - an administrator's included -
     * does not exist here rather than being forbidden, exactly as the list never names it.
     */
    private function findOrNotFound(int $id, AssignmentRepository $assignmentRepository, ProgramRepository $programRepository): Assignment
    {
        $assignment = $assignmentRepository->findLive($id) ?? throw $this->createNotFoundException();

        if (!$this->isAmong($assignment->getProgram(), $this->teachingPrograms($programRepository))) {
            throw $this->createNotFoundException();
        }

        if (!$this->isGranted(AssignmentVoter::MANAGE, $assignment)) {
            throw $this->createNotFoundException();
        }

        return $assignment;
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }
}
