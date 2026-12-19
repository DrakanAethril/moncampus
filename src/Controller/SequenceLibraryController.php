<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresFeature;
use App\Entity\ContentShare;
use App\Entity\LibraryBlocTag;
use App\Entity\LibraryNiveauTag;
use App\Entity\LibraryOptionTag;
use App\Entity\LibraryResource;
use App\Entity\Program;
use App\Entity\QuizTemplate;
use App\Entity\SeancePhaseTemplate;
use App\Entity\SeanceTemplate;
use App\Entity\SequenceFolder;
use App\Entity\SequenceTemplate;
use App\Entity\User;
use App\Enum\ContentShareScope;
use App\Enum\Feature;
use App\Enum\LibraryResourceSourceType;
use App\Form\LibraryResourceType;
use App\Form\SeancePhaseTemplateType;
use App\Form\SeanceTemplateType;
use App\Form\SequenceInstantiateType;
use App\Form\SequenceTemplateType;
use App\Repository\ContentShareRepository;
use App\Repository\LibraryBlocTagRepository;
use App\Repository\LibraryNiveauTagRepository;
use App\Repository\LibraryOptionTagRepository;
use App\Repository\LibraryResourceRepository;
use App\Repository\ProgramRepository;
use App\Repository\QuizTemplateRepository;
use App\Repository\SeancePhaseTemplateRepository;
use App\Repository\SeanceTemplateRepository;
use App\Repository\SequenceFolderRepository;
use App\Repository\SequenceInstanceRepository;
use App\Repository\SequenceTemplateRepository;
use App\Security\Voter\SequenceTemplateVoter;
use App\Service\ContentShareAudience;
use App\Service\FileUploadService;
use App\Service\FormValue;
use App\Service\JsonRequestPayload;
use App\Service\LibraryTagResolver;
use App\Service\PostValue;
use App\Service\QueryValue;
use App\Service\SequenceFolderTree;
use App\Service\SequenceInstantiationService;
use App\Service\SequenceJsonExporter;
use App\Service\SequencePromptCatalog;
use App\Service\SequenceQuizBoard;
use App\Service\UploadIntake;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

// A teacher's personal teaching-sequence library - see
// design/validated/teaching-sequence-library.md. Deliberately not Program-scoped (unlike most of
// this app's controllers): SequenceTemplate/SeanceTemplate/SeancePhaseTemplate are owned by a
// teacher, browsable only by that teacher (or staff, via SequenceTemplateVoter::EDIT) - there's no
// cross-teacher shared/discoverable library in this pass. Instantiating a template against a real
// Program is what bridges into the Program-scoped side (App\Controller\ProgramSequenceInstanceController).
#[IsGranted(new Expression('is_granted("ROLE_TEACHER") or is_granted("ROLE_ADMIN") or is_granted("ROLE_STAFF") or is_granted("ROLE_STAFF-LEAD")'))]
#[RequiresFeature(Feature::SequenceLibrary)]
class SequenceLibraryController extends AbstractController
{
    use SequenceLibraryFolderTrait;

    private const string RESOURCE_UPLOAD_PREFIX = 'library-resources/';

    /**
     * The library's one listing screen, since the classement: a rail of folders on the left, what the
     * current folder holds on the right - sub-folders first, then the séquences.
     *
     * The three tag filters narrow **the folder being looked at**, not the whole library: the folder
     * is where the teacher is standing, and a filter that silently left it would make the rail's
     * highlighted row a lie. Finding a séquence whose folder has been forgotten is search()'s job.
     */
    #[Route(path: '/library/sequences', name: 'app_library_sequences')]
    public function list(Request $request, SequenceTemplateRepository $repository, SequenceFolderRepository $folders, SequenceFolderTree $tree, LibraryNiveauTagRepository $niveauTagRepository, LibraryOptionTagRepository $optionTagRepository, LibraryBlocTagRepository $blocTagRepository): Response
    {
        return $this->browseSequences(null, $request, $repository, $folders, $tree, $niveauTagRepository, $optionTagRepository, $blocTagRepository);
    }

    #[Route(path: '/library/sequences/folder/{folderId}', name: 'app_library_sequences_folder', requirements: ['folderId' => '\d+'])]
    public function folder(int $folderId, Request $request, SequenceTemplateRepository $repository, SequenceFolderRepository $folders, SequenceFolderTree $tree, LibraryNiveauTagRepository $niveauTagRepository, LibraryOptionTagRepository $optionTagRepository, LibraryBlocTagRepository $blocTagRepository): Response
    {
        return $this->browseSequences($this->loadSequenceFolder($folders, $folderId), $request, $repository, $folders, $tree, $niveauTagRepository, $optionTagRepository, $blocTagRepository);
    }

    /**
     * The title search, over the whole library at once - the way back to a séquence whose folder the
     * teacher has forgotten, which is what a classement takes away from a flat list.
     *
     * A GET, per the repository's rule for a "show me a result" form: a POST would have to redirect.
     */
    #[Route(path: '/library/sequences/search', name: 'app_library_sequences_search', methods: ['GET'])]
    public function search(Request $request, SequenceTemplateRepository $repository, SequenceFolderRepository $folders, SequenceFolderTree $tree): Response
    {
        $teacher = $this->currentUser();
        $terms = QueryValue::trimmed($request, 'q');

        return $this->render('library/sequences_search.html.twig', [
            'terms' => $terms,
            'sequenceTemplates' => '' === $terms ? [] : $repository->searchByTitle($teacher, $terms),
            'rail' => $this->sequenceRailTree($folders, $tree, $teacher),
            'currentFolder' => null,
        ]);
    }

    private function browseSequences(?SequenceFolder $folder, Request $request, SequenceTemplateRepository $repository, SequenceFolderRepository $folders, SequenceFolderTree $tree, LibraryNiveauTagRepository $niveauTagRepository, LibraryOptionTagRepository $optionTagRepository, LibraryBlocTagRepository $blocTagRepository): Response
    {
        $teacher = $this->currentUser();
        // nullableInt rather than getInt(), which throws on the empty string an unselected filter
        // submits instead of treating it like "not provided" - this used to be spelt out by hand
        // here, and the hand-written version is exactly what other screens got wrong.
        $niveauId = QueryValue::nullableInt($request, 'niveau');
        $optionId = QueryValue::nullableInt($request, 'option');
        $blocId = QueryValue::nullableInt($request, 'bloc');

        $niveau = null !== $niveauId ? $niveauTagRepository->find($niveauId) : null;
        $option = null !== $optionId ? $optionTagRepository->find($optionId) : null;
        $bloc = null !== $blocId ? $blocTagRepository->find($blocId) : null;

        return $this->render('library/sequences.html.twig', [
            'currentFolder' => $folder,
            'ancestors' => $this->sequenceAncestorsOf($folders, $folder),
            // Folders first, then séquences - two lists rather than one sorted set: a folder is a
            // place and a séquence is a thing, and a listing that interleaves them makes the reader
            // check the icon on every line.
            'folderRows' => array_map(
                static fn (SequenceFolder $child): array => [
                    'folder' => $child,
                    // At any depth, not just directly inside: a folder holding only sub-folders would
                    // otherwise read as empty.
                    'sequenceCount' => $repository->countInSubtree($child),
                ],
                $folders->findChildren($teacher, $folder),
            ),
            'sequenceTemplates' => $repository->findInFolder($teacher, $folder, $niveau, $option, $bloc),
            'rail' => $this->sequenceRailTree($folders, $tree, $teacher),
            'tagOptions' => $this->libraryTagOptions($niveauTagRepository, $optionTagRepository, $blocTagRepository),
            'selectedNiveauId' => $niveau?->getId(),
            'selectedOptionId' => $option?->getId(),
            'selectedBlocId' => $bloc?->getId(),
        ]);
    }

    #[Route(path: '/library/sequences/new', name: 'app_library_sequences_new')]
    #[Route(path: '/library/sequences/{id}/edit', name: 'app_library_sequences_edit')]
    public function form(Request $request, EntityManagerInterface $entityManager, SequenceTemplateRepository $repository, SequenceFolderRepository $folders, LibraryTagResolver $tagResolver, LibraryNiveauTagRepository $niveauTagRepository, LibraryOptionTagRepository $optionTagRepository, LibraryBlocTagRepository $blocTagRepository, ?int $id = null): Response
    {
        $sequenceTemplate = null !== $id ? $this->findSequenceOrNotFound($repository, $id) : null;
        $isEdit = null !== $sequenceTemplate;

        if (!$isEdit) {
            // « + Nouvelle séquence » from inside a folder files the séquence there, which is the
            // whole point of being in one - the alternative has the teacher move every new séquence
            // by hand. `form_start()` carries no action, so the folder survives the POST in the
            // query string it was opened with.
            $folder = $this->loadSequenceFolder($folders, QueryValue::nullableInt($request, 'folder'));
            $sequenceTemplate = new SequenceTemplate($this->currentUser());
            $sequenceTemplate->setFolder($folder);
            // Last of its folder: the manual order is folder-local since the classement.
            $sequenceTemplate->setOrder($repository->maxOrderIn($this->currentUser(), $folder) + 1);
        } else {
            $this->denyAccessUnlessGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);
        }

        $form = $this->createForm(SequenceTemplateType::class, $sequenceTemplate);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->applyTags($sequenceTemplate, $request, $tagResolver, $niveauTagRepository, $optionTagRepository, $blocTagRepository);

            $entityManager->persist($sequenceTemplate);
            $entityManager->flush();

            $this->addFlash('success', $isEdit ? 'sequenceTemplateUpdatedFlashMessage' : 'sequenceTemplateCreatedFlashMessage');

            return $this->redirectToRoute('app_library_sequences_show', ['id' => $sequenceTemplate->getId()]);
        }

        return $this->render('library/sequence_new.html.twig', [
            'folderTrail' => $this->sequenceFolderTrailOf($folders, $sequenceTemplate, $this->currentUser()),
            'form' => $form,
            'isEdit' => $isEdit,
            'tagOptions' => $this->libraryTagOptions($niveauTagRepository, $optionTagRepository, $blocTagRepository),
            'currentNiveauLabel' => $sequenceTemplate->getNiveau()?->getLabel(),
            'currentOptionLabel' => $sequenceTemplate->getOption()?->getLabel(),
            'currentBlocLabels' => array_map(static fn (LibraryBlocTag $bloc): string => $bloc->getLabel(), $sequenceTemplate->getBlocs()->toArray()),
        ]);
    }

    // A distinct literal segment ("reorder", not a numeric {id}) placed before show()'s
    // '/library/sequences/{id}' below - same reasoning as seancesReorder()/phasesReorder(): that
    // route accepts any method and {id} has no digit-only requirement, so a POST here would
    // otherwise match it first instead of landing here. Always scoped to the current user's own
    // library (same as list()) - there's no "reorder someone else's library" mode.
    #[Route(path: '/library/sequences/reorder', name: 'app_library_sequences_reorder', methods: ['POST'])]
    public function sequencesReorder(Request $request, EntityManagerInterface $entityManager, SequenceTemplateRepository $repository): JsonResponse
    {
        $this->assertValidReorderToken('library_sequences_reorder', $request);

        $sequenceTemplatesById = [];
        foreach ($repository->findForTeacher($this->currentUser()) as $sequenceTemplate) {
            $sequenceTemplatesById[$sequenceTemplate->getId()] = $sequenceTemplate;
        }

        foreach ($this->reorderedIds($request) as $position => $sequenceId) {
            ($sequenceTemplatesById[$sequenceId] ?? null)?->setOrder($position + 1);
        }

        $entityManager->flush();

        return $this->json(['success' => true]);
    }

    // Digits only, so that a literal two-segment path is not swallowed here. The reorder route above
    // is protected by being declared first, which only works inside this file: the séquence import
    // assistant lives in its own controller (App\Controller\SequenceImportController) and its
    // '/library/sequences/assistant' would otherwise arrive as {id} = "assistant".
    #[Route(path: '/library/sequences/{id}', name: 'app_library_sequences_show', requirements: ['id' => '\d+'])]
    public function show(
        int $id,
        SequenceTemplateRepository $repository,
        SequenceQuizBoard $quizBoard,
        QuizTemplateRepository $quizRepository,
        LibraryNiveauTagRepository $niveauTagRepository,
        LibraryOptionTagRepository $optionTagRepository,
        LibraryBlocTagRepository $blocTagRepository,
        ContentShareRepository $shares,
        ContentShareAudience $shareAudience,
        SequenceFolderRepository $folders,
    ): Response {
        // Fetch-joined rather than found: the quiz card reads two collections of quizzes on two levels
        // for every séance (SequenceTemplateRepository::findWithQuizzes()).
        $sequenceTemplate = $this->findSequenceOrNotFound($repository, $id, $repository->findWithQuizzes($id));
        $canEdit = $this->isGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);
        // Sharing is an act of authorship: the owner, and **not** staff on their behalf - unlike
        // EDIT just above. See App\Service\ContentShareAccess.
        $canShare = $sequenceTemplate->getTeacher() === $this->currentUser();
        $existingShares = $canShare ? $shares->findForSubject($sequenceTemplate) : [];

        return $this->render('library/sequence_show.html.twig', [
            'folderTrail' => $this->sequenceFolderTrailOf($folders, $sequenceTemplate, $this->currentUser()),
            'sequenceTemplate' => $sequenceTemplate,
            'canEdit' => $canEdit,
            'canShare' => $canShare,
            'shares' => $existingShares,
            'shareGroups' => $canShare ? $shareAudience->pickableGroups() : [],
            'shareMemberCounts' => $this->shareMemberCounts($existingShares, $shareAudience),
            'quizBoard' => $quizBoard->forSequence($sequenceTemplate),
            // The picker offers the séquence owner's library, never the reader's: staff attaching on
            // their behalf hand over a quiz that teacher can actually launch afterwards.
            'pickableQuizzes' => $canEdit ? $quizRepository->findPickable($sequenceTemplate->getTeacher()) : [],
            'attachedQuizIds' => $this->quizIdsOf($sequenceTemplate->getQuizTemplates()),
            'resourceForm' => $canEdit ? $this->createForm(LibraryResourceType::class) : null,
            'tagOptions' => $this->libraryTagOptions($niveauTagRepository, $optionTagRepository, $blocTagRepository),
        ]);
    }

    /**
     * The resolved size of every `group` share of the modal's list - « Équipe SIO — 11 personnes ».
     *
     * @param list<ContentShare> $shares
     *
     * @return array<int, int>
     */
    private function shareMemberCounts(array $shares, ContentShareAudience $audience): array
    {
        $counts = [];

        foreach ($shares as $share) {
            if (ContentShareScope::Group === $share->getScope()) {
                $counts[(int) $share->getId()] = $audience->memberCount($share->getGroupIds());
            }
        }

        return $counts;
    }

    /**
     * The séquence written back out as "moncampus-sequence/1" - the format's own round trip.
     *
     * It is what makes revision possible ("ajoute une séance de remédiation", carried to a model and
     * pasted back into the assistant), and it documents the format better than prose: an exporter and
     * an importer that disagree fail a test rather than a teacher (App\Service\SequenceJsonExporter).
     */
    #[Route(path: '/library/sequences/{id}/export', name: 'app_library_sequences_export', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function export(int $id, SequenceTemplateRepository $repository, SequenceJsonExporter $exporter): Response
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($repository, $id);

        $response = new Response($exporter->export($sequenceTemplate));
        $response->headers->set('Content-Type', 'application/json; charset=utf-8');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition('attachment', $exporter->fileName($sequenceTemplate)));

        return $response;
    }

    /**
     * « Faire relire ma séquence » - a prompt that asks for a critique and brings nothing back.
     *
     * The cheapest screen of the whole feature, and the one that states the relationship: the model
     * reads, the teacher decides. There is deliberately no « appliquer les suggestions » - a critique
     * the application could apply would be a séquence the application had written.
     */
    #[Route(path: '/library/sequences/{id}/review', name: 'app_library_sequences_review', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function review(int $id, SequenceTemplateRepository $repository, SequenceJsonExporter $exporter): Response
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($repository, $id);

        return $this->render('library/sequence_review.html.twig', [
            'sequenceTemplate' => $sequenceTemplate,
            'prompt' => SequencePromptCatalog::reviewPrompt($exporter->export($sequenceTemplate)),
        ]);
    }

    #[Route(path: '/library/sequences/{id}/remove', name: 'app_library_sequences_remove', methods: ['POST'])]
    public function remove(int $id, Request $request, EntityManagerInterface $entityManager, SequenceTemplateRepository $repository): Response
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($repository, $id);
        $this->denyAccessUnlessGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);

        if (!$this->isCsrfTokenValid('library_sequences_remove', $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $entityManager->remove($sequenceTemplate);
        $entityManager->flush();

        $this->addFlash('success', 'sequenceTemplateRemovedFlashMessage');

        return $this->redirectToRoute('app_library_sequences');
    }

    /**
     * Deleting from the listing: one row's « Supprimer » or the ticked rows' « Supprimer la
     * sélection », both through this one door.
     *
     * The call is checked whole before anything is deleted: an id that is not there, or a séquence
     * this person may not edit, refuses the whole selection - half a selection deleted would leave
     * the teacher guessing which half. What goes with a séquence is what remove() takes: its séances,
     * their phases and resources, its shares. The copies already made for a class are independent
     * (`SequenceInstance::$sourceTemplate` is SET NULL) and stay.
     */
    #[Route(path: '/library/sequences/remove', name: 'app_library_sequences_remove_many', methods: ['POST'])]
    public function removeMany(Request $request, EntityManagerInterface $entityManager, SequenceTemplateRepository $repository, SequenceFolderRepository $folders, TranslatorInterface $translator): Response
    {
        if (!$this->isCsrfTokenValid('library_sequences_remove', PostValue::string($request, '_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $templates = [];
        foreach (array_unique(PostValue::intList($request, 'ids')) as $id) {
            $template = $this->findSequenceOrNotFound($repository, $id);
            $this->denyAccessUnlessGranted(SequenceTemplateVoter::EDIT, $template);
            $templates[] = $template;
        }

        // Back to the folder the page was showing, read from the request rather than from a deleted
        // row; a folder that is not this teacher's is simply ignored.
        $folderId = PostValue::nullableInt($request, 'folder');
        $folder = null !== $folderId ? $folders->find($folderId) : null;
        $back = null !== $folder && $folder->getOwner() === $this->currentUser()
            ? $this->redirectToRoute('app_library_sequences_folder', ['folderId' => $folder->getId()])
            : $this->redirectToRoute('app_library_sequences');

        if ([] === $templates) {
            return $back;
        }

        foreach ($templates as $template) {
            $entityManager->remove($template);
        }
        $entityManager->flush();

        $this->addFlash('success', $translator->trans('librarySequencesRemovedFlashMessage', ['%count%' => \count($templates)]));

        return $back;
    }

    #[Route(path: '/library/sequences/{id}/resources', name: 'app_library_sequences_resources_new', methods: ['POST'])]
    public function sequenceResourceAdd(int $id, Request $request, EntityManagerInterface $entityManager, SequenceTemplateRepository $repository, UploadIntake $uploadIntake, LibraryTagResolver $tagResolver, LibraryNiveauTagRepository $niveauTagRepository, LibraryOptionTagRepository $optionTagRepository, LibraryBlocTagRepository $blocTagRepository): Response
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($repository, $id);
        $this->denyAccessUnlessGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);

        $this->handleResourceForm($request, $entityManager, $uploadIntake, $tagResolver, $niveauTagRepository, $optionTagRepository, $blocTagRepository, static function (LibraryResource $resource) use ($sequenceTemplate): void {
            $resource->setSequenceTemplate($sequenceTemplate);
        });

        return $this->redirectToRoute('app_library_sequences_show', ['id' => $sequenceTemplate->getId()]);
    }

    #[Route(path: '/library/sequences/{id}/resources/{resourceId}/delete', name: 'app_library_sequences_resources_delete', methods: ['POST'])]
    public function sequenceResourceDelete(int $id, int $resourceId, Request $request, EntityManagerInterface $entityManager, SequenceTemplateRepository $repository, LibraryResourceRepository $resourceRepository, FileUploadService $fileUploadService): Response
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($repository, $id);
        $this->denyAccessUnlessGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);

        $resource = $resourceRepository->find($resourceId) ?? throw $this->createNotFoundException();
        if ($resource->getSequenceTemplate()?->getId() !== $sequenceTemplate->getId()) {
            throw $this->createNotFoundException();
        }

        $this->deleteResource($resource, $request, $entityManager, $fileUploadService);

        return $this->redirectToRoute('app_library_sequences_show', ['id' => $sequenceTemplate->getId()]);
    }

    // One instantiation per (template, class), enforced twice on purpose: the classes already served
    // are shown disabled in the picker so the dead end is never offered, and the submission is
    // re-checked against the database, which is the enforcement - the rendered list is only a
    // snapshot, and two tabs (or a colleague instantiating the same pair meanwhile) would otherwise
    // slip a duplicate through. A duplicate is not a harmless extra row: the copies are frozen and
    // independent, so the class's pool would show the same séquence twice with no way to tell which
    // one is being taught.
    #[Route(path: '/library/sequences/{id}/instantiate', name: 'app_library_sequences_instantiate')]
    public function instantiate(int $id, Request $request, SequenceTemplateRepository $repository, ProgramRepository $programRepository, SequenceInstanceRepository $instanceRepository, SequenceInstantiationService $instantiationService, TranslatorInterface $translator, SequenceFolderRepository $folders): Response
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($repository, $id);
        $this->denyAccessUnlessGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);

        $instantiatedPrograms = $instanceRepository->findProgramsInstantiatedFrom($sequenceTemplate);
        $instantiatedProgramIds = array_values(array_filter(array_map(
            static fn (Program $program): ?int => $program->getId(),
            $instantiatedPrograms,
        )));

        $programs = $this->instantiablePrograms($programRepository);
        $remaining = array_filter(
            $programs,
            static fn (Program $program): bool => !\in_array($program->getId(), $instantiatedProgramIds, true),
        );

        $form = $this->createForm(SequenceInstantiateType::class, null, [
            'programs' => $programs,
            'unavailable_program_ids' => $instantiatedProgramIds,
            'unavailable_suffix' => ' '.$translator->trans('sequenceAlreadyInstantiatedOptionSuffix'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Program $program */
            $program = $form->get('program')->getData();

            if ($instanceRepository->hasInstanceFor($sequenceTemplate, $program)) {
                $form->get('program')->addError(new FormError($translator->trans('sequenceAlreadyInstantiatedError')));
            } else {
                $instantiationService->instantiateSequence($sequenceTemplate, $program, $this->currentUser());

                $this->addFlash('success', 'sequenceInstantiatedFlashMessage');

                return $this->redirectToRoute('app_library_sequences');
            }
        }

        return $this->render('library/sequence_instantiate.html.twig', [
            'folderTrail' => $this->sequenceFolderTrailOf($folders, $sequenceTemplate, $this->currentUser()),
            'sequenceTemplate' => $sequenceTemplate,
            'form' => $form,
            'instantiatedPrograms' => $instantiatedPrograms,
            'hasInstantiableProgram' => [] !== $remaining,
        ]);
    }

    // A distinct literal segment ("reorder", not a numeric {id}) placed before seanceShow()'s
    // '/library/sequences/{sequenceId}/sessions/{id}' route below - same reasoning as
    // LaptopController's lend-candidates route: Symfony tries routes in declaration order and
    // {id} has no digit-only requirement, so a POST here would otherwise match seanceShow()
    // first (that route accepts any method) instead of landing here.
    #[Route(path: '/library/sequences/{id}/sessions/reorder', name: 'app_library_seances_reorder', methods: ['POST'])]
    public function seancesReorder(int $id, Request $request, EntityManagerInterface $entityManager, SequenceTemplateRepository $repository): JsonResponse
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($repository, $id);
        $this->denyAccessUnlessGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);
        $this->assertValidReorderToken('library_seances_reorder', $request);

        $seanceTemplatesById = [];
        foreach ($sequenceTemplate->getSeanceTemplates() as $seanceTemplate) {
            $seanceTemplatesById[$seanceTemplate->getId()] = $seanceTemplate;
        }

        foreach ($this->reorderedIds($request) as $position => $seanceId) {
            ($seanceTemplatesById[$seanceId] ?? null)?->setOrdre($position + 1);
        }

        $entityManager->flush();

        return $this->json(['success' => true]);
    }

    #[Route(path: '/library/sequences/{sequenceId}/sessions/new', name: 'app_library_seances_new')]
    #[Route(path: '/library/sequences/{sequenceId}/sessions/{id}/edit', name: 'app_library_seances_edit')]
    public function seanceForm(int $sequenceId, Request $request, EntityManagerInterface $entityManager, SequenceTemplateRepository $sequenceRepository, SeanceTemplateRepository $seanceRepository, TranslatorInterface $translator, SequenceFolderRepository $folders, ?int $id = null): Response
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($sequenceRepository, $sequenceId);
        $this->denyAccessUnlessGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);

        $seanceTemplate = null !== $id ? $this->findSeanceOrNotFound($seanceRepository, $sequenceTemplate, $id) : null;
        $isEdit = null !== $seanceTemplate;

        if (!$isEdit) {
            $seanceTemplate = new SeanceTemplate($sequenceTemplate);
            $seanceTemplate->setOrdre(\count($sequenceTemplate->getSeanceTemplates()) + 1);
        }

        $form = $this->createForm(SeanceTemplateType::class, $seanceTemplate);
        $form->handleRequest($request);

        // "Si la case est cochée on doit saisir le type d'évaluation", and conversely unticking it
        // clears the nature. Done here rather than with a constraint on the entity because the
        // checkbox is an unmapped form control with no counterpart to validate against - the entity
        // only ever knows a nullable nature. Adding the error before isValid() is read is what makes
        // the form re-render with it instead of saving a half-filled state.
        if ($form->isSubmitted()) {
            if ($form->get('hasEvaluation')->getData()) {
                if (null === $seanceTemplate->getEvaluationNature()) {
                    $form->get('evaluationNature')->addError(new FormError($translator->trans('seanceTemplateEvaluationNatureRequiredError')));
                }
            } else {
                $seanceTemplate->setEvaluationNature(null);
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($form->getData());
            $entityManager->flush();

            $this->addFlash('success', $isEdit ? 'seanceTemplateUpdatedFlashMessage' : 'seanceTemplateCreatedFlashMessage');

            return $this->redirectToRoute('app_library_seances_show', ['sequenceId' => $sequenceTemplate->getId(), 'id' => $seanceTemplate->getId()]);
        }

        return $this->render('library/seance_new.html.twig', [
            'folderTrail' => $this->sequenceFolderTrailOf($folders, $sequenceTemplate, $this->currentUser()),
            'form' => $form,
            'isEdit' => $isEdit,
            'sequenceTemplate' => $sequenceTemplate,
        ]);
    }

    #[Route(path: '/library/sequences/{sequenceId}/sessions/{id}', name: 'app_library_seances_show')]
    public function seanceShow(
        int $sequenceId,
        int $id,
        SequenceTemplateRepository $sequenceRepository,
        SeanceTemplateRepository $seanceRepository,
        SequenceQuizBoard $quizBoard,
        QuizTemplateRepository $quizRepository,
        LibraryNiveauTagRepository $niveauTagRepository,
        LibraryOptionTagRepository $optionTagRepository,
        LibraryBlocTagRepository $blocTagRepository,
        ContentShareRepository $shares,
        ContentShareAudience $shareAudience,
        SequenceFolderRepository $folders,
    ): Response {
        $sequenceTemplate = $this->findSequenceOrNotFound($sequenceRepository, $sequenceId);
        $seanceTemplate = $this->findSeanceOrNotFound($seanceRepository, $sequenceTemplate, $id);
        $canEdit = $this->isGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);
        // A séance is shared by its author alone - the séquence's owner, since a séance has no owner
        // of its own. Staff do not hand it around on their behalf.
        $canShare = $sequenceTemplate->getTeacher() === $this->currentUser();
        $existingShares = $canShare ? $shares->findForSubject($seanceTemplate) : [];

        return $this->render('library/seance_show.html.twig', [
            'folderTrail' => $this->sequenceFolderTrailOf($folders, $sequenceTemplate, $this->currentUser()),
            'sequenceTemplate' => $sequenceTemplate,
            'seanceTemplate' => $seanceTemplate,
            'canEdit' => $canEdit,
            'canShare' => $canShare,
            'shares' => $existingShares,
            'shareGroups' => $canShare ? $shareAudience->pickableGroups() : [],
            'shareMemberCounts' => $this->shareMemberCounts($existingShares, $shareAudience),
            'quizBoard' => $quizBoard->forSeance($seanceTemplate),
            'pickableQuizzes' => $canEdit ? $quizRepository->findPickable($sequenceTemplate->getTeacher()) : [],
            'attachedQuizIds' => $this->quizIdsOf($seanceTemplate->getQuizTemplates()),
            'resourceForm' => $canEdit ? $this->createForm(LibraryResourceType::class) : null,
            'tagOptions' => $this->libraryTagOptions($niveauTagRepository, $optionTagRepository, $blocTagRepository),
        ]);
    }

    #[Route(path: '/library/sequences/{sequenceId}/sessions/{id}/remove', name: 'app_library_seances_remove', methods: ['POST'])]
    public function seanceRemove(int $sequenceId, int $id, Request $request, EntityManagerInterface $entityManager, SequenceTemplateRepository $sequenceRepository, SeanceTemplateRepository $seanceRepository): Response
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($sequenceRepository, $sequenceId);
        $this->denyAccessUnlessGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);
        $seanceTemplate = $this->findSeanceOrNotFound($seanceRepository, $sequenceTemplate, $id);

        if (!$this->isCsrfTokenValid('library_seances_remove', $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $entityManager->remove($seanceTemplate);
        $entityManager->flush();

        $this->addFlash('success', 'seanceTemplateRemovedFlashMessage');

        return $this->redirectToRoute('app_library_sequences_show', ['id' => $sequenceTemplate->getId()]);
    }

    #[Route(path: '/library/sequences/{sequenceId}/sessions/{id}/resources', name: 'app_library_seances_resources_new', methods: ['POST'])]
    public function seanceResourceAdd(int $sequenceId, int $id, Request $request, EntityManagerInterface $entityManager, SequenceTemplateRepository $sequenceRepository, SeanceTemplateRepository $seanceRepository, UploadIntake $uploadIntake, LibraryTagResolver $tagResolver, LibraryNiveauTagRepository $niveauTagRepository, LibraryOptionTagRepository $optionTagRepository, LibraryBlocTagRepository $blocTagRepository): Response
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($sequenceRepository, $sequenceId);
        $this->denyAccessUnlessGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);
        $seanceTemplate = $this->findSeanceOrNotFound($seanceRepository, $sequenceTemplate, $id);

        $this->handleResourceForm($request, $entityManager, $uploadIntake, $tagResolver, $niveauTagRepository, $optionTagRepository, $blocTagRepository, static function (LibraryResource $resource) use ($seanceTemplate): void {
            $resource->setSeanceTemplate($seanceTemplate);
        });

        return $this->redirectToRoute('app_library_seances_show', ['sequenceId' => $sequenceTemplate->getId(), 'id' => $seanceTemplate->getId()]);
    }

    #[Route(path: '/library/sequences/{sequenceId}/sessions/{id}/resources/{resourceId}/delete', name: 'app_library_seances_resources_delete', methods: ['POST'])]
    public function seanceResourceDelete(int $sequenceId, int $id, int $resourceId, Request $request, EntityManagerInterface $entityManager, SequenceTemplateRepository $sequenceRepository, SeanceTemplateRepository $seanceRepository, LibraryResourceRepository $resourceRepository, FileUploadService $fileUploadService): Response
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($sequenceRepository, $sequenceId);
        $this->denyAccessUnlessGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);
        $seanceTemplate = $this->findSeanceOrNotFound($seanceRepository, $sequenceTemplate, $id);

        $resource = $resourceRepository->find($resourceId) ?? throw $this->createNotFoundException();
        if ($resource->getSeanceTemplate()?->getId() !== $seanceTemplate->getId()) {
            throw $this->createNotFoundException();
        }

        $this->deleteResource($resource, $request, $entityManager, $fileUploadService);

        return $this->redirectToRoute('app_library_seances_show', ['sequenceId' => $sequenceTemplate->getId(), 'id' => $seanceTemplate->getId()]);
    }

    // A séance used to be instantiable on its own, detached from any séquence ("gap filling").
    // Removed with the screen that listed the result: since the Progression pédagogique module took
    // over planning, only App\Service\ProgressionPlacementService writes SeanceInstance::
    // $lessonSession, and it only ever walks the séances of a SequenceInstance - so a standalone
    // séance could never reach a créneau again. Instantiate the séquence and plan it from the
    // progression instead. Existing rows are left in the database, untouched and unreferenced.

    // Same routing-order reasoning as seancesReorder() above, relative to phaseShow() below.
    #[Route(path: '/library/sequences/{sequenceId}/sessions/{seanceId}/phases/reorder', name: 'app_library_phases_reorder', methods: ['POST'])]
    public function phasesReorder(int $sequenceId, int $seanceId, Request $request, EntityManagerInterface $entityManager, SequenceTemplateRepository $sequenceRepository, SeanceTemplateRepository $seanceRepository): JsonResponse
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($sequenceRepository, $sequenceId);
        $this->denyAccessUnlessGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);
        $seanceTemplate = $this->findSeanceOrNotFound($seanceRepository, $sequenceTemplate, $seanceId);
        $this->assertValidReorderToken('library_phases_reorder', $request);

        $phaseTemplatesById = [];
        foreach ($seanceTemplate->getSeancePhaseTemplates() as $phaseTemplate) {
            $phaseTemplatesById[$phaseTemplate->getId()] = $phaseTemplate;
        }

        foreach ($this->reorderedIds($request) as $position => $phaseId) {
            ($phaseTemplatesById[$phaseId] ?? null)?->setOrdre($position + 1);
        }

        $entityManager->flush();

        return $this->json(['success' => true]);
    }

    #[Route(path: '/library/sequences/{sequenceId}/sessions/{seanceId}/phases/new', name: 'app_library_phases_new')]
    #[Route(path: '/library/sequences/{sequenceId}/sessions/{seanceId}/phases/{id}/edit', name: 'app_library_phases_edit')]
    public function phaseForm(int $sequenceId, int $seanceId, Request $request, EntityManagerInterface $entityManager, SequenceTemplateRepository $sequenceRepository, SeanceTemplateRepository $seanceRepository, SeancePhaseTemplateRepository $phaseRepository, SequenceFolderRepository $folders, ?int $id = null): Response
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($sequenceRepository, $sequenceId);
        $this->denyAccessUnlessGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);
        $seanceTemplate = $this->findSeanceOrNotFound($seanceRepository, $sequenceTemplate, $seanceId);

        $phaseTemplate = null !== $id ? $this->findPhaseOrNotFound($phaseRepository, $seanceTemplate, $id) : null;
        $isEdit = null !== $phaseTemplate;

        if (!$isEdit) {
            $phaseTemplate = new SeancePhaseTemplate($seanceTemplate);
            $phaseTemplate->setOrdre(\count($seanceTemplate->getSeancePhaseTemplates()) + 1);
        }

        $form = $this->createForm(SeancePhaseTemplateType::class, $phaseTemplate);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($form->getData());
            $entityManager->flush();

            $this->addFlash('success', $isEdit ? 'seancePhaseTemplateUpdatedFlashMessage' : 'seancePhaseTemplateCreatedFlashMessage');

            return $this->redirectToRoute('app_library_phases_show', ['sequenceId' => $sequenceTemplate->getId(), 'seanceId' => $seanceTemplate->getId(), 'id' => $phaseTemplate->getId()]);
        }

        return $this->render('library/phase_new.html.twig', [
            'folderTrail' => $this->sequenceFolderTrailOf($folders, $sequenceTemplate, $this->currentUser()),
            'form' => $form,
            'isEdit' => $isEdit,
            'sequenceTemplate' => $sequenceTemplate,
            'seanceTemplate' => $seanceTemplate,
        ]);
    }

    #[Route(path: '/library/sequences/{sequenceId}/sessions/{seanceId}/phases/{id}', name: 'app_library_phases_show')]
    public function phaseShow(int $sequenceId, int $seanceId, int $id, SequenceTemplateRepository $sequenceRepository, SeanceTemplateRepository $seanceRepository, SeancePhaseTemplateRepository $phaseRepository, LibraryNiveauTagRepository $niveauTagRepository, LibraryOptionTagRepository $optionTagRepository, LibraryBlocTagRepository $blocTagRepository, SequenceFolderRepository $folders): Response
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($sequenceRepository, $sequenceId);
        $seanceTemplate = $this->findSeanceOrNotFound($seanceRepository, $sequenceTemplate, $seanceId);
        $phaseTemplate = $this->findPhaseOrNotFound($phaseRepository, $seanceTemplate, $id);
        $canEdit = $this->isGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);

        return $this->render('library/phase_show.html.twig', [
            'folderTrail' => $this->sequenceFolderTrailOf($folders, $sequenceTemplate, $this->currentUser()),
            'sequenceTemplate' => $sequenceTemplate,
            'seanceTemplate' => $seanceTemplate,
            'phaseTemplate' => $phaseTemplate,
            'canEdit' => $canEdit,
            'resourceForm' => $canEdit ? $this->createForm(LibraryResourceType::class) : null,
            'tagOptions' => $this->libraryTagOptions($niveauTagRepository, $optionTagRepository, $blocTagRepository),
        ]);
    }

    #[Route(path: '/library/sequences/{sequenceId}/sessions/{seanceId}/phases/{id}/remove', name: 'app_library_phases_remove', methods: ['POST'])]
    public function phaseRemove(int $sequenceId, int $seanceId, int $id, Request $request, EntityManagerInterface $entityManager, SequenceTemplateRepository $sequenceRepository, SeanceTemplateRepository $seanceRepository, SeancePhaseTemplateRepository $phaseRepository): Response
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($sequenceRepository, $sequenceId);
        $this->denyAccessUnlessGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);
        $seanceTemplate = $this->findSeanceOrNotFound($seanceRepository, $sequenceTemplate, $seanceId);
        $phaseTemplate = $this->findPhaseOrNotFound($phaseRepository, $seanceTemplate, $id);

        if (!$this->isCsrfTokenValid('library_phases_remove', $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $entityManager->remove($phaseTemplate);
        $entityManager->flush();

        $this->addFlash('success', 'seancePhaseTemplateRemovedFlashMessage');

        return $this->redirectToRoute('app_library_seances_show', ['sequenceId' => $sequenceTemplate->getId(), 'id' => $seanceTemplate->getId()]);
    }

    #[Route(path: '/library/sequences/{sequenceId}/sessions/{seanceId}/phases/{id}/resources', name: 'app_library_phases_resources_new', methods: ['POST'])]
    public function phaseResourceAdd(int $sequenceId, int $seanceId, int $id, Request $request, EntityManagerInterface $entityManager, SequenceTemplateRepository $sequenceRepository, SeanceTemplateRepository $seanceRepository, SeancePhaseTemplateRepository $phaseRepository, UploadIntake $uploadIntake, LibraryTagResolver $tagResolver, LibraryNiveauTagRepository $niveauTagRepository, LibraryOptionTagRepository $optionTagRepository, LibraryBlocTagRepository $blocTagRepository): Response
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($sequenceRepository, $sequenceId);
        $this->denyAccessUnlessGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);
        $seanceTemplate = $this->findSeanceOrNotFound($seanceRepository, $sequenceTemplate, $seanceId);
        $phaseTemplate = $this->findPhaseOrNotFound($phaseRepository, $seanceTemplate, $id);

        $this->handleResourceForm($request, $entityManager, $uploadIntake, $tagResolver, $niveauTagRepository, $optionTagRepository, $blocTagRepository, static function (LibraryResource $resource) use ($phaseTemplate): void {
            $resource->setSeancePhaseTemplate($phaseTemplate);
        });

        return $this->redirectToRoute('app_library_phases_show', ['sequenceId' => $sequenceTemplate->getId(), 'seanceId' => $seanceTemplate->getId(), 'id' => $phaseTemplate->getId()]);
    }

    #[Route(path: '/library/sequences/{sequenceId}/sessions/{seanceId}/phases/{id}/resources/{resourceId}/delete', name: 'app_library_phases_resources_delete', methods: ['POST'])]
    public function phaseResourceDelete(int $sequenceId, int $seanceId, int $id, int $resourceId, Request $request, EntityManagerInterface $entityManager, SequenceTemplateRepository $sequenceRepository, SeanceTemplateRepository $seanceRepository, SeancePhaseTemplateRepository $phaseRepository, LibraryResourceRepository $resourceRepository, FileUploadService $fileUploadService): Response
    {
        $sequenceTemplate = $this->findSequenceOrNotFound($sequenceRepository, $sequenceId);
        $this->denyAccessUnlessGranted(SequenceTemplateVoter::EDIT, $sequenceTemplate);
        $seanceTemplate = $this->findSeanceOrNotFound($seanceRepository, $sequenceTemplate, $seanceId);
        $phaseTemplate = $this->findPhaseOrNotFound($phaseRepository, $seanceTemplate, $id);

        $resource = $resourceRepository->find($resourceId) ?? throw $this->createNotFoundException();
        if ($resource->getSeancePhaseTemplate()?->getId() !== $phaseTemplate->getId()) {
            throw $this->createNotFoundException();
        }

        $this->deleteResource($resource, $request, $entityManager, $fileUploadService);

        return $this->redirectToRoute('app_library_phases_show', ['sequenceId' => $sequenceTemplate->getId(), 'seanceId' => $seanceTemplate->getId(), 'id' => $phaseTemplate->getId()]);
    }

    // Shared by the sequence/seance/phase resource-add actions - $attach wires the new resource to
    // whichever of the three the caller is actually adding to (exactly one gets set, matching
    // LibraryResource's XOR shape - see its class docblock).
    private function handleResourceForm(Request $request, EntityManagerInterface $entityManager, UploadIntake $uploadIntake, LibraryTagResolver $tagResolver, LibraryNiveauTagRepository $niveauTagRepository, LibraryOptionTagRepository $optionTagRepository, LibraryBlocTagRepository $blocTagRepository, \Closure $attach): void
    {
        $form = $this->createForm(LibraryResourceType::class);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            foreach ($form->getErrors(true) as $error) {
                $this->addFlash('error', $error->getMessage());
            }

            return;
        }

        /** @var \App\Service\StagedUpload|\App\Entity\FileLibraryNode|null $file */
        $file = $form->get('file')->getData();
        $url = $form->get('url')->getData();

        if ((null === $file) === (null === $url)) {
            // Either both empty or both filled - exactly one source is expected.
            $this->addFlash('error', null === $file ? 'libraryResourceMissingSourceFlashMessage' : 'libraryResourceBothSourcesFlashMessage');

            return;
        }

        $resource = new LibraryResource($this->currentUser(), FormValue::string($form, 'label'));
        $attach($resource);

        $teacher = $this->currentUser();
        foreach ($tagResolver->resolveMany($blocTagRepository, LibraryBlocTag::class, $teacher, PostValue::all($request, 'blocs')) as $bloc) {
            $resource->addBloc($bloc);
        }
        $resource->setNiveau($tagResolver->resolveOne($niveauTagRepository, LibraryNiveauTag::class, $teacher, $request->request->get('niveau')));
        $resource->setOption($tagResolver->resolveOne($optionTagRepository, LibraryOptionTag::class, $teacher, $request->request->get('option')));

        if (null !== $file) {
            $extension = UploadIntake::extension($file);
            $key = $uploadIntake->store($file, self::RESOURCE_UPLOAD_PREFIX, sprintf('%s.%s', bin2hex(random_bytes(8)), $extension));
            $resource->setType(LibraryResourceSourceType::Upload);
            $resource->setStorageKey($key);
            $resource->setLibraryNode(UploadIntake::libraryNodeOf($file));
        } else {
            $resource->setType(LibraryResourceSourceType::Link);
            $resource->setUrl($url);
        }

        $entityManager->persist($resource);
        $entityManager->flush();

        $this->addFlash('success', 'libraryResourceAddedFlashMessage');
    }

    private function deleteResource(LibraryResource $resource, Request $request, EntityManagerInterface $entityManager, FileUploadService $fileUploadService): void
    {
        if (!$this->isCsrfTokenValid('library_resource_delete', $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        if (LibraryResourceSourceType::Upload === $resource->getType() && null !== $resource->getStorageKey()) {
            $fileUploadService->delete($resource->getStorageKey());
        }

        $entityManager->remove($resource);
        $entityManager->flush();

        $this->addFlash('success', 'libraryResourceRemovedFlashMessage');
    }

    // Always the current user's OWN classes, staff included - instantiating a séquence means
    // "je vais enseigner ceci à cette classe", so a list of every Program in the school was never
    // a useful choice and made the right one hard to find. Deliberately NOT gated on
    // StructureAccessChecker::isStaff() the way most pickers in the app are: that check answers
    // "may this user reach that Program's pages", which is a different question from "does this
    // user teach it".
    //
    // Only Programs with the timetable feature on are offered - instantiating against one without
    // it would create SeanceInstances that can never be scheduled (every action in
    // ProgramSequenceInstanceController requires it), a dead end better prevented here than
    // discovered later.
    /** @return list<Program> */
    private function instantiablePrograms(ProgramRepository $programRepository): array
    {
        return array_values(array_filter(
            $programRepository->findAllForTeacher($this->currentUser()),
            static fn (Program $program): bool => $program->isTimetableManagementEnabled(),
        ));
    }

    // Resolves the raw niveau/option/blocs[] request fields (see App\Form\SequenceTemplateType's
    // docblock for why they aren't real form fields) into this teacher's tags, creating any that
    // don't exist yet. Replaces the blocs collection wholesale rather than diffing, since there's
    // no Symfony Form CollectionType handling the add/remove for us here.
    private function applyTags(SequenceTemplate $sequenceTemplate, Request $request, LibraryTagResolver $tagResolver, LibraryNiveauTagRepository $niveauTagRepository, LibraryOptionTagRepository $optionTagRepository, LibraryBlocTagRepository $blocTagRepository): void
    {
        $teacher = $this->currentUser();

        $sequenceTemplate->setNiveau($tagResolver->resolveOne($niveauTagRepository, LibraryNiveauTag::class, $teacher, $request->request->get('niveau')));
        $sequenceTemplate->setOption($tagResolver->resolveOne($optionTagRepository, LibraryOptionTag::class, $teacher, $request->request->get('option')));

        foreach ($sequenceTemplate->getBlocs()->toArray() as $bloc) {
            $sequenceTemplate->removeBloc($bloc);
        }
        foreach ($tagResolver->resolveMany($blocTagRepository, LibraryBlocTag::class, $teacher, PostValue::all($request, 'blocs')) as $bloc) {
            $sequenceTemplate->addBloc($bloc);
        }
    }

    // Feeds the niveau/option/blocs <select> preload options (Tom Select create-or-reuse) on the
    // sequence form and every resource-attach form - always this teacher's own tags only.
    /** @return array{niveau: list<LibraryNiveauTag>, option: list<LibraryOptionTag>, blocs: list<LibraryBlocTag>} */
    private function libraryTagOptions(LibraryNiveauTagRepository $niveauTagRepository, LibraryOptionTagRepository $optionTagRepository, LibraryBlocTagRepository $blocTagRepository): array
    {
        $teacher = $this->currentUser();

        return [
            'niveau' => $niveauTagRepository->findAllForTeacher($teacher),
            'option' => $optionTagRepository->findAllForTeacher($teacher),
            'blocs' => $blocTagRepository->findAllForTeacher($teacher),
        ];
    }

    private function assertValidReorderToken(string $tokenId, Request $request): void
    {
        if (!$this->isCsrfTokenValid($tokenId, $request->headers->get('X-CSRF-Token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    // Shared by seancesReorder()/phasesReorder() - the JS controller (sortable_reorder_controller.js)
    // POSTs {"ids": [...]} with the dragged list's full new id order, read once here.
    /** @return list<int> */
    private function reorderedIds(Request $request): array
    {
        $ids = JsonRequestPayload::fromRequest($request)->ids();

        return array_map(intval(...), $ids);
    }

    /**
     * The door onto one séquence - its owner, staff, **or a colleague it was shared with**
     * (design/validated/content-sharing-between-teachers.md). VIEW is deliberately the widest thing
     * this helper grants: every action that writes calls denyAccessUnlessGranted(EDIT) of its own
     * right after, so a reader reaches the show screens, the export and the review prompt, and
     * nothing else.
     */
    /**
     * What « Associer un quiz » must not offer twice: the ids already attached at *this* level.
     *
     * @param Collection<int, QuizTemplate> $quizzes
     *
     * @return list<int>
     */
    private function quizIdsOf(Collection $quizzes): array
    {
        $ids = [];
        foreach ($quizzes as $quiz) {
            $ids[] = (int) $quiz->getId();
        }

        return $ids;
    }

    private function findSequenceOrNotFound(SequenceTemplateRepository $repository, int $id, ?SequenceTemplate $preloaded = null): SequenceTemplate
    {
        $sequenceTemplate = $preloaded ?? $repository->find($id) ?? throw $this->createNotFoundException();

        if (!$this->isGranted(SequenceTemplateVoter::VIEW, $sequenceTemplate)) {
            throw $this->createNotFoundException();
        }

        return $sequenceTemplate;
    }

    private function findSeanceOrNotFound(SeanceTemplateRepository $repository, SequenceTemplate $sequenceTemplate, int $id): SeanceTemplate
    {
        $seanceTemplate = $repository->find($id) ?? throw $this->createNotFoundException();

        if ($seanceTemplate->getSequenceTemplate()->getId() !== $sequenceTemplate->getId()) {
            throw $this->createNotFoundException();
        }

        return $seanceTemplate;
    }

    private function findPhaseOrNotFound(SeancePhaseTemplateRepository $repository, SeanceTemplate $seanceTemplate, int $id): SeancePhaseTemplate
    {
        $phaseTemplate = $repository->find($id) ?? throw $this->createNotFoundException();

        if ($phaseTemplate->getSeanceTemplate()->getId() !== $seanceTemplate->getId()) {
            throw $this->createNotFoundException();
        }

        return $phaseTemplate;
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }
}
