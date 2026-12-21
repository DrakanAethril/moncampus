<?php

declare(strict_types=1);

namespace App\Controller\CollaborativeDocument;

use App\Attribute\RequiresFeature;
use App\Entity\CollaborativeDocumentCopy;
use App\Entity\OfficeFileRevision;
use App\Entity\User;
use App\Enum\Feature;
use App\Repository\OfficeFileRevisionRepository;
use App\Security\Voter\CollaborativeDocumentVoter;
use App\Service\CollaborativeDocument\CollaborativeDocumentContributions;
use App\Service\CollaborativeDocument\CollaborativeDocumentLive;
use App\Service\CollaborativeDocument\CollaborativeDocumentPermissions;
use App\Service\FileLibraryWriter;
use App\Service\FileLibraryWriteRefused;
use App\Service\OnlyOffice\OfficeFileSaver;
use App\Service\OnlyOffice\OfficeFileStorage;
use App\Service\OnlyOffice\OnlyOfficeCommandClient;
use App\Service\OnlyOffice\OnlyOfficeConfigBuilder;
use App\Service\OnlyOffice\OnlyOfficeSettings;
use App\Service\OnlyOffice\OnlyOfficeUnavailable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mercure\Authorization;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A copy of a share (§9): the full-page editor its members, the share's author and the class's
 * teachers open - in the mode CollaborativeDocumentPermissions reads at every opening - and, for the
 * share's author, its revisions and « Copier dans ma bibliothèque ».
 */
#[RequiresFeature(Feature::CollaborativeDocuments)]
class CopyController extends AbstractController
{
    use CollaborativeDocumentControllerTrait;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CollaborativeDocumentPermissions $permissions,
        private readonly CollaborativeDocumentLive $live,
        private readonly OnlyOfficeSettings $settings,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route(path: '/collaborative-documents/copies/{id}', name: 'app_collaborative_document_copy', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function editor(int $id, Request $request, Authorization $authorization, HubInterface $hub): Response
    {
        $copy = $this->copy($this->entityManager, $id, CollaborativeDocumentVoter::OPEN_COPY);
        $share = $copy->getShare();
        $user = $this->currentUser();
        $topic = $this->live->copyTopic($copy);
        $follows = $this->isGranted(CollaborativeDocumentVoter::FOLLOW_SHARE, $share);

        return $this->render('collaborative_document/editor.html.twig', [
            'title' => $share->getDocument()->getTitle(),
            'subtitle' => $copy->getLabel(),
            'type' => $copy->getOfficeFile()->getType(),
            'back' => $follows
                ? $this->generateUrl('app_collaborative_document_share_show', ['id' => $share->getId()])
                : $this->generateUrl('app_my_collaborative_documents'),
            'configUrl' => $this->generateUrl('app_collaborative_document_copy_config', ['id' => $id]),
            'apiUrl' => $this->settings->isConfigured() ? $this->settings->apiScriptUrl() : '',
            'mercureUrl' => $this->liveUrl($request, $authorization, $hub, [$topic]),
            'topic' => $topic,
            'editableUntil' => $share->getEditableUntil(),
            'frozenAt' => $copy->getOfficeFile()->getFrozenAt(),
            'mode' => $this->permissions->copyMode($copy, $user),
            'teammates' => $copy->hasMember($user) ? array_values(array_filter($copy->getStudents(), static fn (User $student): bool => $student !== $user)) : [],
        ]);
    }

    /**
     * Asked at every opening and after every signal: the mode is read again (the copy may have been
     * frozen or reopened meanwhile), never cached.
     */
    #[Route(path: '/collaborative-documents/copies/{id}/editor-config', name: 'app_collaborative_document_copy_config', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function editorConfig(int $id, OnlyOfficeConfigBuilder $builder, CollaborativeDocumentContributions $contributions): JsonResponse
    {
        $copy = $this->copy($this->entityManager, $id, CollaborativeDocumentVoter::OPEN_COPY);
        $mode = $this->permissions->copyMode($copy, $this->currentUser());
        if (null === $mode) {
            throw $this->createNotFoundException();
        }
        if (!$this->settings->isConfigured()) {
            return $this->json(['error' => 'not_configured'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $share = $copy->getShare();
        $file = $copy->getOfficeFile();
        $isAuthor = $share->isAuthoredBy($this->currentUser());

        return $this->json([
            'config' => $builder->build($file, $share->getDocument()->getTitle().' - '.$copy->getLabel(), $mode, $this->currentUser(), canReview: $isAuthor),
            'mode' => $mode->value,
            'frozenAt' => $file->getFrozenAt()?->format(\DATE_ATOM),
            'connected' => array_map(static fn (User $user): string => OnlyOfficeConfigBuilder::shortName($user), $contributions->presence([$file])[(int) $file->getId()] ?? []),
        ], Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    #[Route(path: '/collaborative-documents/copies/{id}/revisions', name: 'app_collaborative_document_copy_revisions', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function revisions(int $id, OfficeFileRevisionRepository $revisions, CollaborativeDocumentContributions $contributions): Response
    {
        $copy = $this->copy($this->entityManager, $id, CollaborativeDocumentVoter::OPEN_COPY);
        $share = $copy->getShare();
        if (!$this->isGranted(CollaborativeDocumentVoter::MANAGE_SHARE, $share)) {
            throw $this->createNotFoundException();
        }

        return $this->render('collaborative_document/revisions.html.twig', [
            'copy' => $copy,
            'share' => $share,
            'document' => $share->getDocument(),
            'revisions' => array_reverse($revisions->findForFile($copy->getOfficeFile())),
            'authors' => $this->authorsOf($revisions->findForFile($copy->getOfficeFile())),
        ]);
    }

    #[Route(path: '/collaborative-documents/copies/{id}/revisions/{revision}/download', name: 'app_collaborative_document_copy_revision_download', requirements: ['id' => '\d+', 'revision' => '\d+'], methods: ['GET'])]
    public function downloadRevision(int $id, int $revision, OfficeFileStorage $storage): RedirectResponse
    {
        [$copy, $found] = $this->revision($id, $revision);

        return new RedirectResponse($storage->downloadUrl(
            $found->getStorageKey(),
            OnlyOfficeConfigBuilder::filename(\sprintf('%s - %s - r%d', $copy->getShare()->getDocument()->getTitle(), $copy->getLabel(), $found->getNumber()), $copy->getOfficeFile()),
        ));
    }

    /** « Restaurer »: a new version, never a rewritten one; whoever is in the file is let go first. */
    #[Route(path: '/collaborative-documents/copies/{id}/revisions/{revision}/restore', name: 'app_collaborative_document_copy_revision_restore', requirements: ['id' => '\d+', 'revision' => '\d+'], methods: ['POST'])]
    public function restore(int $id, int $revision, Request $request, OfficeFileSaver $saver, OnlyOfficeCommandClient $commands, LoggerInterface $logger): Response
    {
        $this->assertToken($request);
        [$copy, $found] = $this->revision($id, $revision);
        $file = $copy->getOfficeFile();

        if ($file->hasSession()) {
            try {
                $commands->drop($file->getEditingKey());
            } catch (OnlyOfficeUnavailable $exception) {
                $logger->warning('OnlyOffice could not be asked to let a restored file go.', ['officeFile' => $file->getId(), 'exception' => $exception]);
            }
        }

        $saver->restore($file, $found, $this->clock->now());
        $this->live->fileChanged($file);
        $this->addFlash('success', 'collabRevisionRestoredFlashMessage');

        return $this->redirectToRoute('app_collaborative_document_copy_revisions', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /** « Copier dans ma bibliothèque »: the copy's current version, at the root of one's file library. */
    #[Route(path: '/collaborative-documents/copies/{id}/to-library', name: 'app_collaborative_document_copy_to_library', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toLibrary(int $id, Request $request, OfficeFileStorage $storage, FileLibraryWriter $writer): Response
    {
        $this->assertToken($request);
        $copy = $this->copy($this->entityManager, $id, CollaborativeDocumentVoter::OPEN_COPY);
        $share = $copy->getShare();
        if (!$this->isGranted(CollaborativeDocumentVoter::MANAGE_SHARE, $share)) {
            throw $this->createNotFoundException();
        }

        try {
            $writer->write(
                $this->currentUser(),
                null,
                OnlyOfficeConfigBuilder::filename($share->getDocument()->getTitle().' - '.$copy->getLabel(), $copy->getOfficeFile()),
                $storage->read($copy->getOfficeFile()->getStorageKey()),
            );
            $this->addFlash('success', 'collabCopyToLibraryFlashMessage');
        } catch (FileLibraryWriteRefused $refused) {
            $this->addFlash('error', $refused->getMessage());
        }

        return $this->redirectToRoute('app_collaborative_document_share_show', ['id' => $share->getId()], Response::HTTP_SEE_OTHER);
    }

    /** @return array{CollaborativeDocumentCopy, OfficeFileRevision} */
    private function revision(int $id, int $revision): array
    {
        $copy = $this->copy($this->entityManager, $id, CollaborativeDocumentVoter::OPEN_COPY);
        if (!$this->isGranted(CollaborativeDocumentVoter::MANAGE_SHARE, $copy->getShare())) {
            throw $this->createNotFoundException();
        }

        $found = $this->entityManager->find(OfficeFileRevision::class, $revision);
        if (null === $found || $found->getOfficeFile() !== $copy->getOfficeFile()) {
            throw $this->createNotFoundException();
        }

        return [$copy, $found];
    }

    /**
     * @param list<OfficeFileRevision> $revisions
     *
     * @return array<int, User>
     */
    private function authorsOf(array $revisions): array
    {
        $ids = [];
        foreach ($revisions as $revision) {
            $ids = [...$ids, ...array_keys($revision->getAuthors())];
        }
        $users = [];
        foreach ([] === $ids ? [] : $this->entityManager->getRepository(User::class)->findBy(['id' => array_values(array_unique($ids))]) as $user) {
            $users[(int) $user->getId()] = $user;
        }

        return $users;
    }
}
