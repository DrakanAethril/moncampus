<?php

declare(strict_types=1);

namespace App\Controller\CollaborativeDocument;

use App\Attribute\RequiresFeature;
use App\Entity\CollaborativeDocumentShare;
use App\Entity\FileLibraryNode;
use App\Entity\User;
use App\Enum\Feature;
use App\Enum\OfficeEditorMode;
use App\Enum\OfficeFileType;
use App\Form\CollaborativeDocument\CollaborativeDocumentType;
use App\Repository\CollaborativeDocumentRepository;
use App\Repository\CollaborativeDocumentShareRepository;
use App\Repository\UserRepository;
use App\Security\Voter\CollaborativeDocumentVoter;
use App\Service\ClassBoard\ClassBoardPrograms;
use App\Service\CollaborativeDocument\CollaborativeDocumentContributions;
use App\Service\CollaborativeDocument\CollaborativeDocumentCreator;
use App\Service\CollaborativeDocument\CollaborativeDocumentLive;
use App\Service\FormValue;
use App\Service\OnlyOffice\OfficeFileStorage;
use App\Service\OnlyOffice\OnlyOfficeConfigBuilder;
use App\Service\OnlyOffice\OnlyOfficeSettings;
use App\Service\QueryValue;
use App\Service\StagedUpload;
use App\Service\UploadIntake;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mercure\Authorization;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Outils › Animer la classe › « Documents collaboratifs » (design/validated/collaborative-office-
 * documents.md §9): one's documents and those one co-writes, « Nouveau document », a document's page
 * and its editor.
 */
#[IsGranted(new Expression('is_granted("ROLE_TEACHER") or is_granted("ROLE_ADMIN") or is_granted("ROLE_STAFF") or is_granted("ROLE_STAFF-LEAD")'))]
#[RequiresFeature(Feature::CollaborativeDocuments)]
class DocumentController extends AbstractController
{
    use CollaborativeDocumentControllerTrait;

    /** Who may be a co-author: a colleague who teaches. */
    private const array CO_AUTHOR_ROLES = ['ROLE_TEACHER'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CollaborativeDocumentRepository $documents,
        private readonly CollaborativeDocumentShareRepository $shares,
        private readonly OnlyOfficeSettings $settings,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route(path: '/collaborative-documents', name: 'app_collaborative_documents', methods: ['GET'])]
    public function index(Request $request, ClassBoardPrograms $programs): Response
    {
        $user = $this->currentUser();
        $documents = $this->documents->findForUser($user);
        $classes = $programs->linkable($user);

        // `?class=` lists the shares made to one of one's classes (§9); an unknown value is the
        // whole list - a filter never 404s.
        $filter = QueryValue::trimmed($request, 'class');
        $program = null;
        foreach ($classes as $candidate) {
            if ((string) $candidate->getId() === $filter) {
                $program = $candidate;
            }
        }

        $sharesByDocument = [];
        foreach ($documents as $document) {
            $sharesByDocument[(int) $document->getId()] = $this->shares->findForDocument($document);
        }

        return $this->render('collaborative_document/index.html.twig', [
            'documents' => $documents,
            'sharesByDocument' => $sharesByDocument,
            'programs' => $classes,
            'program' => $program,
            'classShares' => null === $program ? [] : array_values(array_filter(
                $this->shares->findForPrograms([$program]),
                fn (CollaborativeDocumentShare $share): bool => $this->isGranted(CollaborativeDocumentVoter::FOLLOW_SHARE, $share),
            )),
            'configured' => $this->settings->isConfigured(),
        ]);
    }

    #[Route(path: '/collaborative-documents/new', name: 'app_collaborative_document_new', methods: ['GET', 'POST'])]
    public function create(Request $request, CollaborativeDocumentCreator $creator): Response
    {
        $form = $this->createForm(CollaborativeDocumentType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $title = FormValue::trimmed($form, 'title');
            $type = $form->get('type')->getData();
            $model = $form->get('model')->getData();
            $model = $model instanceof StagedUpload || $model instanceof FileLibraryNode ? $model : null;

            if (null !== $model && null === OfficeFileType::fromFilename(UploadIntake::originalName($model))) {
                $form->get('model')->addError(new FormError($this->translator->trans('collabDocumentModelRefusedMessage')));
            } elseif ('' === $title && null === $model) {
                $form->get('title')->addError(new FormError($this->translator->trans('collabDocumentTitleRequiredMessage')));
            } else {
                $document = $creator->create($this->currentUser(), $title, $type instanceof OfficeFileType ? $type : OfficeFileType::Word, $model);
                $this->addFlash('success', 'collabDocumentCreatedFlashMessage');

                return $this->redirectToRoute('app_collaborative_document_show', ['id' => $document->getId()], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('collaborative_document/new.html.twig', [
            'form' => $form,
            'configured' => $this->settings->isConfigured(),
        ]);
    }

    #[Route(path: '/collaborative-documents/{id}', name: 'app_collaborative_document_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, CollaborativeDocumentContributions $contributions): Response
    {
        $document = $this->document($this->entityManager, $id, CollaborativeDocumentVoter::WRITE);
        $user = $this->currentUser();

        return $this->render('collaborative_document/show.html.twig', [
            'document' => $document,
            'canManage' => $this->isGranted(CollaborativeDocumentVoter::MANAGE, $document),
            'shares' => array_values(array_filter(
                $this->shares->findForDocument($document),
                fn (CollaborativeDocumentShare $share): bool => $this->isGranted(CollaborativeDocumentVoter::FOLLOW_SHARE, $share),
            )),
            'presence' => $contributions->presence([$document->getOfficeFile()])[(int) $document->getOfficeFile()->getId()] ?? [],
            'me' => $user,
            'configured' => $this->settings->isConfigured(),
        ]);
    }

    /** The editor, full page (§9): the document's writers, in editing. */
    #[Route(path: '/collaborative-documents/{id}/edit', name: 'app_collaborative_document_edit', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function edit(int $id, Request $request, Authorization $authorization, HubInterface $hub, CollaborativeDocumentLive $live): Response
    {
        $document = $this->document($this->entityManager, $id, CollaborativeDocumentVoter::WRITE);

        return $this->render('collaborative_document/editor.html.twig', [
            'title' => $document->getTitle(),
            'type' => $document->getOfficeFile()->getType(),
            'back' => $this->generateUrl('app_collaborative_document_show', ['id' => $id]),
            'configUrl' => $this->generateUrl('app_collaborative_document_editor_config', ['id' => $id]),
            'apiUrl' => $this->settings->isConfigured() ? $this->settings->apiScriptUrl() : '',
            'mercureUrl' => $this->liveUrl($request, $authorization, $hub, [$live->documentTopic($document)]),
            'topic' => $live->documentTopic($document),
            'editableUntil' => null,
            'frozenAt' => null,
            'mode' => OfficeEditorMode::Edit,
        ]);
    }

    /** Asked again at every opening, never cached (§4.2). */
    #[Route(path: '/collaborative-documents/{id}/editor-config', name: 'app_collaborative_document_editor_config', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function editorConfig(int $id, OnlyOfficeConfigBuilder $builder, CollaborativeDocumentContributions $contributions): JsonResponse
    {
        $document = $this->document($this->entityManager, $id, CollaborativeDocumentVoter::WRITE);
        if (!$this->settings->isConfigured()) {
            return $this->json(['error' => 'not_configured'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $file = $document->getOfficeFile();

        return $this->json([
            'config' => $builder->build($file, $document->getTitle(), OfficeEditorMode::Edit, $this->currentUser(), canReview: true),
            'mode' => OfficeEditorMode::Edit->value,
            'connected' => array_map(static fn (User $user): string => OnlyOfficeConfigBuilder::shortName($user), $contributions->presence([$file])[(int) $file->getId()] ?? []),
        ], Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    #[Route(path: '/collaborative-documents/{id}/download', name: 'app_collaborative_document_download', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function download(int $id, OfficeFileStorage $storage): RedirectResponse
    {
        $document = $this->document($this->entityManager, $id, CollaborativeDocumentVoter::WRITE);
        $file = $document->getOfficeFile();

        return new RedirectResponse($storage->downloadUrl($file->getStorageKey(), OnlyOfficeConfigBuilder::filename($document->getTitle(), $file)));
    }

    #[Route(path: '/collaborative-documents/{id}/rename', name: 'app_collaborative_document_rename', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function rename(int $id, Request $request): Response
    {
        $this->assertToken($request);
        $document = $this->document($this->entityManager, $id, CollaborativeDocumentVoter::MANAGE);
        $title = trim($request->request->getString('title'));

        if ('' === $title) {
            $this->addFlash('error', 'collabDocumentTitleRequiredMessage');
        } else {
            $document->rename(mb_substr($title, 0, 180));
            $this->entityManager->flush();
            $this->addFlash('success', 'collabDocumentRenamedFlashMessage');
        }

        return $this->redirectToRoute('app_collaborative_document_show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    #[Route(path: '/collaborative-documents/{id}/co-authors', name: 'app_collaborative_document_co_authors', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function coAuthors(int $id, Request $request, UserRepository $users): Response
    {
        $this->assertToken($request);
        $document = $this->document($this->entityManager, $id, CollaborativeDocumentVoter::MANAGE);

        $ids = array_values(array_filter(array_map('intval', $request->request->all('coAuthors')), static fn (int $userId): bool => $userId > 0));
        $document->setCoAuthors(array_filter(
            [] === $ids ? [] : $users->findByIds($ids),
            static fn (User $user): bool => [] !== array_intersect(self::CO_AUTHOR_ROLES, $user->getRoles()),
        ));
        $this->entityManager->flush();
        $this->addFlash('success', 'collabDocumentCoAuthorsSavedFlashMessage');

        return $this->redirectToRoute('app_collaborative_document_show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /** The co-author picker - tomselect + ajax, the platform's rule for picking people. */
    #[Route(path: '/collaborative-documents/colleagues', name: 'app_collaborative_document_colleagues', methods: ['GET'])]
    public function colleagues(Request $request, UserRepository $users): JsonResponse
    {
        return $this->json([
            'results' => array_map(static fn (User $user): array => [
                'id' => $user->getId(),
                'text' => $user->getDisplayName() ?? $user->getUsername(),
            ], \array_slice($users->findActiveMatchingAnyRole(self::CO_AUTHOR_ROLES, [(int) $this->currentUser()->getId()], QueryValue::trimmed($request, 'q')), 0, 20)),
            'pagination' => ['more' => false],
        ]);
    }

    /**
     * Deleting the document takes its shares off the screens too; the copies are pupils' work and
     * stay two years after their freeze (§5); the purge forgets the files
     * (app:purge-platform-activity).
     */
    #[Route(path: '/collaborative-documents/{id}/delete', name: 'app_collaborative_document_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request): Response
    {
        $this->assertToken($request);
        $document = $this->document($this->entityManager, $id, CollaborativeDocumentVoter::MANAGE);
        $now = new \DateTimeImmutable();

        $document->delete($now);
        foreach ($this->shares->findForDocument($document) as $share) {
            $share->delete($now);
        }
        $this->entityManager->flush();
        $this->addFlash('success', 'collabDocumentDeletedFlashMessage');

        return $this->redirectToRoute('app_collaborative_documents', [], Response::HTTP_SEE_OTHER);
    }
}
