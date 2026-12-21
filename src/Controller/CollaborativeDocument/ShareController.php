<?php

declare(strict_types=1);

namespace App\Controller\CollaborativeDocument;

use App\Attribute\RequiresFeature;
use App\Entity\CollaborativeDocumentCopy;
use App\Entity\CollaborativeDocumentShare;
use App\Entity\GroupBatch;
use App\Entity\Program;
use App\Entity\User;
use App\Enum\CollaborativeDocumentDistribution;
use App\Enum\Feature;
use App\Repository\GroupBatchRepository;
use App\Security\Voter\CollaborativeDocumentVoter;
use App\Service\ClassBoard\ClassBoardPrograms;
use App\Service\CollaborativeDocument\CollaborativeDocumentAssignments;
use App\Service\CollaborativeDocument\CollaborativeDocumentContributions;
use App\Service\CollaborativeDocument\CollaborativeDocumentFreezer;
use App\Service\CollaborativeDocument\CollaborativeDocumentLive;
use App\Service\CollaborativeDocument\CollaborativeDocumentRefused;
use App\Service\CollaborativeDocument\CollaborativeDocumentSharer;
use App\Service\CollaborativeDocument\CollaborativeDocumentShareRequest;
use App\Service\OnlyOffice\OnlyOfficeConverter;
use App\Service\OnlyOffice\OnlyOfficeUnavailable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Mercure\Authorization;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * « Partager à des élèves » and a share's follow-up (design/validated/collaborative-office-documents.md
 * §6, §7, §9): one class, a distribution, three dates, a travail à faire or not. Every gesture on a
 * share is its author's; the class's teachers and the document's owner follow it.
 */
#[IsGranted(new Expression('is_granted("ROLE_TEACHER") or is_granted("ROLE_ADMIN") or is_granted("ROLE_STAFF") or is_granted("ROLE_STAFF-LEAD")'))]
#[RequiresFeature(Feature::CollaborativeDocuments)]
class ShareController extends AbstractController
{
    use CollaborativeDocumentControllerTrait;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CollaborativeDocumentSharer $sharer,
        private readonly CollaborativeDocumentAssignments $assignments,
        private readonly CollaborativeDocumentFreezer $freezer,
        private readonly CollaborativeDocumentLive $live,
        private readonly ClassBoardPrograms $programs,
        private readonly GroupBatchRepository $groupBatches,
    ) {
    }

    #[Route(path: '/collaborative-documents/{id}/share', name: 'app_collaborative_document_share_new', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function create(int $id, Request $request): Response
    {
        $document = $this->document($this->entityManager, $id, CollaborativeDocumentVoter::WRITE);
        $classes = $this->programs->linkable($this->currentUser());
        $error = null;

        if ($request->isMethod('POST')) {
            $this->assertToken($request);
            $shareRequest = $this->shareRequest($request, $classes);

            if (null === $shareRequest) {
                $error = 'collabShareProgramRequiredMessage';
            } else {
                try {
                    $share = $this->sharer->share($document, $this->currentUser(), $shareRequest);
                    $this->live->shareChanged($share);
                    $this->addFlash('success', 'collabShareCreatedFlashMessage');

                    return $this->redirectToRoute('app_collaborative_document_share_show', ['id' => $share->getId()], Response::HTTP_SEE_OTHER);
                } catch (CollaborativeDocumentRefused $refused) {
                    $error = $refused->reasonKey;
                }
            }
        }

        return $this->render('collaborative_document/share_new.html.twig', [
            'document' => $document,
            'classes' => $classes,
            'studentsByProgram' => $this->studentsByProgram($classes),
            'batchesByProgram' => $this->batchesByProgram($classes),
            'distributions' => CollaborativeDocumentDistribution::cases(),
            'values' => $request->request->all(),
            'error' => $error,
        ], new Response(null, null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    /** « Un aperçu dit combien d'exemplaires seront créés et pour qui » - the plan share() follows. */
    #[Route(path: '/collaborative-documents/{id}/share/preview', name: 'app_collaborative_document_share_preview', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function preview(int $id, Request $request): Response
    {
        $this->document($this->entityManager, $id, CollaborativeDocumentVoter::WRITE);
        $shareRequest = $this->shareRequest($request, $this->programs->linkable($this->currentUser()));

        return $this->render('collaborative_document/_share_preview.html.twig', [
            'plan' => null === $shareRequest ? null : $this->sharer->plan($shareRequest),
        ]);
    }

    #[Route(path: '/collaborative-documents/shares/{id}', name: 'app_collaborative_document_share_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, Request $request, Authorization $authorization, HubInterface $hub, CollaborativeDocumentContributions $contributions): Response
    {
        $share = $this->share($this->entityManager, $id, CollaborativeDocumentVoter::FOLLOW_SHARE);
        $topic = $this->live->shareTopic($share);

        return $this->render('collaborative_document/share_show.html.twig', [
            'share' => $share,
            'document' => $share->getDocument(),
            'canManage' => $this->isGranted(CollaborativeDocumentVoter::MANAGE_SHARE, $share),
            'canOpenDocument' => $this->isGranted(CollaborativeDocumentVoter::WRITE, $share->getDocument()),
            'assignment' => $this->assignments->of($share),
            'mayRecopy' => $this->sharer->mayRecopy($share),
            'students' => CollaborativeDocumentSharer::studentsOf($share->getProgram()),
            'outside' => $this->sharer->studentsOutside($share),
            'mercureUrl' => $this->liveUrl($request, $authorization, $hub, [$topic]),
            'topic' => $topic,
            'cards' => $this->cardsOf($share, $contributions),
        ]);
    }

    /** The copies' cards, which the page asks again when the hub signals a change. */
    #[Route(path: '/collaborative-documents/shares/{id}/cards', name: 'app_collaborative_document_share_cards', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function cards(int $id, CollaborativeDocumentContributions $contributions): Response
    {
        $share = $this->share($this->entityManager, $id, CollaborativeDocumentVoter::FOLLOW_SHARE);

        return $this->render('collaborative_document/_share_cards.html.twig', $this->cardsOf($share, $contributions));
    }

    #[Route(path: '/collaborative-documents/shares/{id}/open-now', name: 'app_collaborative_document_share_open_now', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function openNow(int $id, Request $request): Response
    {
        $share = $this->managed($id, $request);
        $this->freezer->openNow($share);
        $this->addFlash('success', 'collabShareOpenedFlashMessage');

        return $this->back($share);
    }

    #[Route(path: '/collaborative-documents/shares/{id}/freeze-now', name: 'app_collaborative_document_share_freeze_now', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function freezeNow(int $id, Request $request): Response
    {
        $share = $this->managed($id, $request);
        $this->freezer->freezeNow($share);
        $this->addFlash('success', 'collabShareFrozenFlashMessage');

        return $this->back($share);
    }

    #[Route(path: '/collaborative-documents/shares/{id}/reopen', name: 'app_collaborative_document_share_reopen', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reopen(int $id, Request $request): Response
    {
        $share = $this->managed($id, $request);

        try {
            $this->freezer->reopen($share, self::moment($request->request->getString('editableUntil')));
            $this->addFlash('success', 'collabShareReopenedFlashMessage');
        } catch (CollaborativeDocumentRefused $refused) {
            $this->addFlash('error', $refused->reasonKey);
        }

        return $this->back($share);
    }

    #[Route(path: '/collaborative-documents/shares/{id}/dates', name: 'app_collaborative_document_share_dates', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function dates(int $id, Request $request): Response
    {
        $share = $this->managed($id, $request);

        try {
            $this->freezer->reschedule(
                $share,
                self::moment($request->request->getString('opensAt')),
                self::moment($request->request->getString('editableUntil')),
                self::moment($request->request->getString('closesAt')),
            );
            $share->setInstructions(self::instructions($request));
            $this->assignments->sync($share);
            $this->entityManager->flush();
            $this->addFlash('success', 'collabShareDatesSavedFlashMessage');
        } catch (CollaborativeDocumentRefused $refused) {
            $this->addFlash('error', $refused->reasonKey);
        }

        return $this->back($share);
    }

    #[Route(path: '/collaborative-documents/shares/{id}/recopy', name: 'app_collaborative_document_share_recopy', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function recopy(int $id, Request $request): Response
    {
        $share = $this->managed($id, $request);

        try {
            $this->sharer->recopy($share);
            $this->live->shareChanged($share);
            $this->addFlash('success', 'collabShareRecopiedFlashMessage');
        } catch (CollaborativeDocumentRefused $refused) {
            $this->addFlash('error', $refused->reasonKey);
        }

        return $this->back($share);
    }

    /** « Déplacer un élève »: into a copy, or out of the share (`copy` empty). */
    #[Route(path: '/collaborative-documents/shares/{id}/move', name: 'app_collaborative_document_share_move', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function move(int $id, Request $request): Response
    {
        $share = $this->managed($id, $request);
        $student = $this->entityManager->find(User::class, $request->request->getInt('student'));
        $copyId = $request->request->getInt('copy');
        $target = 0 === $copyId ? null : $share->getCopy($copyId);

        if (null === $student || (0 !== $copyId && null === $target)) {
            throw $this->createNotFoundException();
        }

        try {
            $this->sharer->move($share, $student, $target);
            $this->live->shareChanged($share);
            $this->addFlash('success', 'collabShareStudentMovedFlashMessage');
        } catch (CollaborativeDocumentRefused $refused) {
            $this->addFlash('error', $refused->reasonKey);
        }

        return $this->back($share);
    }

    /** « En faire un travail à faire », after the share. */
    #[Route(path: '/collaborative-documents/shares/{id}/assignment', name: 'app_collaborative_document_share_assignment', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function assignment(int $id, Request $request): Response
    {
        $share = $this->managed($id, $request);

        try {
            $this->assignments->attach($share);
            $this->entityManager->flush();
            $this->addFlash('success', 'collabShareAssignmentCreatedFlashMessage');
        } catch (CollaborativeDocumentRefused $refused) {
            $this->addFlash('error', $refused->reasonKey);
        }

        return $this->back($share);
    }

    /** Off the screens, its travail with it; the copies' files stay two years after their freeze (§5). */
    #[Route(path: '/collaborative-documents/shares/{id}/delete', name: 'app_collaborative_document_share_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request): Response
    {
        $share = $this->managed($id, $request);
        $document = $share->getDocument();

        $this->assignments->detach($share, $this->currentUser());
        $share->delete(new \DateTimeImmutable());
        $this->entityManager->flush();
        $this->live->shareChanged($share);
        $this->addFlash('success', 'collabShareDeletedFlashMessage');

        return $this->isGranted(CollaborativeDocumentVoter::WRITE, $document)
            ? $this->redirectToRoute('app_collaborative_document_show', ['id' => $document->getId()], Response::HTTP_SEE_OTHER)
            : $this->redirectToRoute('app_collaborative_documents', [], Response::HTTP_SEE_OTHER);
    }

    /** « Exporter en PDF »: every copy, one .zip, converted by OnlyOffice. */
    #[Route(path: '/collaborative-documents/shares/{id}/export', name: 'app_collaborative_document_share_export', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function export(int $id, OnlyOfficeConverter $converter, LoggerInterface $logger): Response
    {
        $share = $this->share($this->entityManager, $id, CollaborativeDocumentVoter::MANAGE_SHARE);
        $title = $share->getDocument()->getTitle();
        $slugger = new AsciiSlugger('fr');

        $path = tempnam(sys_get_temp_dir(), 'collab-export-');
        if (false === $path) {
            throw new \RuntimeException('No temporary file for the export.');
        }
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);

        try {
            $names = [];
            foreach ($share->getCopies() as $copy) {
                $name = $slugger->slug($copy->getLabel())->toString();
                $name = '' === $name ? 'exemplaire' : $name;
                $names[$name] = ($names[$name] ?? 0) + 1;
                $suffix = 1 === $names[$name] ? '' : '-'.$names[$name];
                $zip->addFromString(\sprintf('%02d-%s%s.pdf', $copy->getPosition(), $name, $suffix), $converter->toPdf($copy->getOfficeFile(), $title.' - '.$copy->getLabel()));
            }
            $zip->close();
        } catch (OnlyOfficeUnavailable $exception) {
            @$zip->close();
            @unlink($path);
            $logger->error('A share could not be exported in PDF.', ['share' => $share->getId(), 'exception' => $exception]);
            $this->addFlash('error', 'collabOfficeUnavailableMessage');

            return $this->back($share);
        }

        $response = new BinaryFileResponse($path);
        $response->deleteFileAfterSend();
        $base = trim(preg_replace('/[\\\\\/:*?"<>|]+/u', ' ', $title.' - '.$share->getProgram()->getName()) ?? '');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $base.'.zip', $slugger->slug($base)->toString().'.zip');

        return $response;
    }

    /** @return array<string, mixed> */
    private function cardsOf(CollaborativeDocumentShare $share, CollaborativeDocumentContributions $contributions): array
    {
        $copies = $share->getCopies();

        return [
            'share' => $share,
            'copies' => $copies,
            'contributions' => $contributions->of($copies),
            'presence' => $contributions->presence(array_map(static fn (CollaborativeDocumentCopy $copy) => $copy->getOfficeFile(), $copies)),
            'canManage' => $this->isGranted(CollaborativeDocumentVoter::MANAGE_SHARE, $share),
        ];
    }

    private function managed(int $id, Request $request): CollaborativeDocumentShare
    {
        $this->assertToken($request);

        return $this->share($this->entityManager, $id, CollaborativeDocumentVoter::MANAGE_SHARE);
    }

    private function back(CollaborativeDocumentShare $share): Response
    {
        return $this->redirectToRoute('app_collaborative_document_share_show', ['id' => $share->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * What the share form submits, or null without a class one may share to.
     *
     * @param list<Program> $classes
     */
    private function shareRequest(Request $request, array $classes): ?CollaborativeDocumentShareRequest
    {
        $programId = $request->request->getInt('program');
        $program = null;
        foreach ($classes as $class) {
            if ($class->getId() === $programId) {
                $program = $class;
            }
        }
        if (null === $program) {
            return null;
        }

        $distribution = CollaborativeDocumentDistribution::tryFrom($request->request->getString('distribution')) ?? CollaborativeDocumentDistribution::WholeClass;
        $batchId = $request->request->getInt('groupBatch');
        $batch = null;
        foreach ($this->batchesByProgram([$program])[(int) $program->getId()] ?? [] as $candidate) {
            if ($candidate->getId() === $batchId) {
                $batch = $candidate;
            }
        }

        return new CollaborativeDocumentShareRequest(
            $program,
            $distribution,
            $batch,
            array_values(array_filter(array_map('intval', $request->request->all('students')), static fn (int $studentId): bool => $studentId > 0)),
            self::moment($request->request->getString('opensAt')),
            self::moment($request->request->getString('editableUntil')),
            self::moment($request->request->getString('closesAt')),
            self::instructions($request),
            $request->request->getBoolean('asAssignment'),
        );
    }

    private static function instructions(Request $request): ?string
    {
        $instructions = trim($request->request->getString('instructions'));

        return '' === $instructions ? null : mb_substr($instructions, 0, 1000);
    }

    /**
     * @param list<Program> $classes
     *
     * @return array<int, list<User>>
     */
    private function studentsByProgram(array $classes): array
    {
        $students = [];
        foreach ($classes as $class) {
            $students[(int) $class->getId()] = CollaborativeDocumentSharer::studentsOf($class);
        }

        return $students;
    }

    /**
     * The lots one may read on these classes - one's own and those shared with one.
     *
     * @param list<Program> $classes
     *
     * @return array<int, list<GroupBatch>>
     */
    private function batchesByProgram(array $classes): array
    {
        $batches = [];
        foreach ([] === $classes ? [] : $this->groupBatches->findAllReadableForTeacherAndPrograms($this->currentUser(), $classes) as $batch) {
            $batches[(int) $batch->getProgram()->getId()][] = $batch;
        }

        return $batches;
    }
}
