<?php

declare(strict_types=1);

namespace App\Controller\ClassBoard;

use App\Attribute\RequiresFeature;
use App\Entity\ClassBoard;
use App\Entity\User;
use App\Enum\Feature;
use App\Repository\ClassBoardRepository;
use App\Repository\UserRepository;
use App\Security\Voter\ClassBoardVoter;
use App\Service\ClassBoard\ClassBoardDrawings;
use App\Service\ClassBoard\ClassBoardDuplicator;
use App\Service\ClassBoard\ClassBoardNaming;
use App\Service\ClassBoard\ClassBoardPrograms;
use App\Service\QueryValue;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * « Tableau virtuel », the list of boards (design/validated/tableau-virtuel.md, §2 and §12): one's
 * own - create, rename, share, duplicate, delete - then the ones colleagues shared. Every action is
 * a plain form posted from the page and answered by a redirect - there is nothing live about a list.
 *
 * A teacher's tool, like the rest of « Animer la classe »: whoever is neither teaching nor staff is
 * answered 404 even where class_tools has been lit for them - for them the screen does not exist,
 * it is not forbidden. Its Classe widgets only ever show a class to whoever teaches there:
 * they ask StructureAccessChecker at every opening.
 */
#[RequiresFeature(Feature::ClassTools)]
#[IsGranted(new Expression('is_granted("ROLE_TEACHER") or is_granted("ROLE_ADMIN") or is_granted("ROLE_STAFF") or is_granted("ROLE_STAFF-LEAD")'), statusCode: 404)]
class ListController extends AbstractController
{
    use ClassBoardControllerTrait;

    private const string CSRF_TOKEN_ID = 'class_board_list';

    #[Route(path: '/tools/boards', name: 'app_class_board_index', methods: ['GET'])]
    public function index(Request $request, ClassBoardRepository $repository, ClassBoardPrograms $programs, ClassBoardNaming $naming): Response
    {
        $user = $this->currentUser();
        $boards = $repository->findForOwner($user);
        $sharedBoards = $repository->findSharedWith($user);

        // The filter offers the classes the boards are actually linked to, plus the ones that may
        // be linked: a class one no longer teaches still has boards to find.
        $linkable = $programs->linkable($user);
        $filterPrograms = [];
        foreach ([...$linkable, ...array_filter(array_map(static fn (ClassBoard $board) => $board->getProgram(), [...$boards, ...$sharedBoards]))] as $program) {
            $filterPrograms[(int) $program->getId()] = $program;
        }

        // « Toutes les classes », one class, or « Sans classe » - the filter only ever narrows.
        $filter = QueryValue::trimmed($request, 'class');
        if ('none' === $filter || ctype_digit($filter)) {
            $classId = 'none' === $filter ? null : (int) $filter;
            $inFilter = static fn (ClassBoard $board): bool => $board->getProgram()?->getId() === $classId;
            $boards = array_values(array_filter($boards, $inFilter));
            $sharedBoards = array_values(array_filter($sharedBoards, $inFilter));
        }

        return $this->render('class_board/index.html.twig', [
            'boards' => $boards,
            'sharedBoards' => $sharedBoards,
            'filter' => $filter,
            'filterPrograms' => array_values($filterPrograms),
            'linkablePrograms' => $linkable,
            'proposedName' => $naming->unique($user, $naming->proposed(new \DateTimeImmutable(), $request->getLocale())),
        ]);
    }

    #[Route(path: '/tools/boards', name: 'app_class_board_create', methods: ['POST'])]
    public function create(Request $request, ClassBoardPrograms $programs, ClassBoardNaming $naming, EntityManagerInterface $entityManager): Response
    {
        $this->assertCsrf($request);
        $user = $this->currentUser();

        $name = trim($request->request->getString('name'));
        if ('' === $name) {
            $name = $naming->proposed(new \DateTimeImmutable(), $request->getLocale());
        }

        $program = null;
        if ('class' === $request->request->getString('link')) {
            $program = $programs->find($user, ctype_digit($request->request->getString('program')) ? (int) $request->request->getString('program') : null);
            if (null === $program) {
                $this->addFlash('error', 'classBoardNoClassChosenFlashMessage');

                return $this->redirectToRoute('app_class_board_index');
            }
        }

        $board = new ClassBoard($user, $naming->unique($user, mb_substr($name, 0, 255)), $program);
        $entityManager->persist($board);
        $entityManager->flush();

        return $this->redirectToRoute('app_class_board_show', ['id' => $board->getId()]);
    }

    // Name and class together, from the same in-page panel. A rename to a name already taken is
    // refused rather than numbered: renaming is a correction, and two rows by the same name would
    // be the very confusion the rule exists to prevent. Changing the class deletes no widget -
    // those that pointed at the old class's objects say « Source introuvable » at the next opening.
    #[Route(path: '/tools/boards/{id}/rename', name: 'app_class_board_rename', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function rename(int $id, Request $request, ClassBoardRepository $repository, ClassBoardPrograms $programs, ClassBoardNaming $naming, EntityManagerInterface $entityManager): Response
    {
        $this->assertCsrf($request);
        $board = $this->findBoard($id, $repository, ClassBoardVoter::MANAGE);
        $user = $this->currentUser();

        $name = mb_substr(trim($request->request->getString('name')), 0, 255);
        if ('' === $name) {
            $this->addFlash('error', 'classBoardEmptyNameFlashMessage');

            return $this->redirectToRoute('app_class_board_index');
        }
        if ($naming->isTaken($user, $name, $board->getId())) {
            $this->addFlash('error', 'classBoardDuplicateNameFlashMessage');

            return $this->redirectToRoute('app_class_board_index');
        }

        $programField = $request->request->getString('program');
        if ('' === $programField) {
            $board->setProgram(null);
        } elseif (ctype_digit($programField) && (int) $programField !== $board->getProgram()?->getId()) {
            $program = $programs->find($user, (int) $programField);
            if (null === $program) {
                throw $this->createNotFoundException();
            }
            $board->setProgram($program);
        }

        $board->setName($name)->markModified($user);
        $entityManager->flush();

        return $this->redirectToRoute('app_class_board_index');
    }

    // The whole list of colleagues at once, whatever class the board is linked to, or none. An empty
    // list stops the sharing. « Modifié » stays what it says: the board itself did not change.
    #[Route(path: '/tools/boards/{id}/share', name: 'app_class_board_share', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function share(int $id, Request $request, ClassBoardRepository $repository, UserRepository $users, EntityManagerInterface $entityManager): Response
    {
        $this->assertCsrf($request);
        $board = $this->findBoard($id, $repository, ClassBoardVoter::MANAGE);

        $ids = array_values(array_filter(array_map(intval(...), $request->request->all('teachers')), static fn (int $teacherId): bool => $teacherId > 0));
        $board->shareWith(array_filter(
            [] === $ids ? [] : $users->findByIds($ids),
            static fn (User $teacher): bool => \in_array('ROLE_TEACHER', $teacher->getRoles(), true),
        ));
        $entityManager->flush();

        $this->addFlash('success', $board->getSharedTeachers()->isEmpty() ? 'classBoardUnsharedFlashMessage' : 'classBoardSharedFlashMessage');

        return $this->redirectToRoute('app_class_board_index');
    }

    /** The colleague picker of « Partager » - tomselect + ajax, the platform's rule for picking people. */
    #[Route(path: '/tools/boards/colleagues', name: 'app_class_board_colleagues', methods: ['GET'])]
    public function colleagues(Request $request, UserRepository $users): JsonResponse
    {
        return $this->json([
            'results' => array_map(static fn (User $user): array => [
                'id' => $user->getId(),
                'text' => $user->getDisplayName() ?? $user->getUsername(),
            ], \array_slice($users->findActiveMatchingRoles(['ROLE_TEACHER'], [(int) $this->currentUser()->getId()], QueryValue::trimmed($request, 'q')), 0, 20)),
            'pagination' => ['more' => false],
        ]);
    }

    #[Route(path: '/tools/boards/{id}/duplicate', name: 'app_class_board_duplicate', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function duplicate(int $id, Request $request, ClassBoardRepository $repository, ClassBoardDuplicator $duplicator): Response
    {
        $this->assertCsrf($request);
        $duplicator->duplicate($this->findBoard($id, $repository), $this->currentUser());

        return $this->redirectToRoute('app_class_board_index');
    }

    #[Route(path: '/tools/boards/{id}/delete', name: 'app_class_board_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(int $id, Request $request, ClassBoardRepository $repository, ClassBoardDrawings $drawings, EntityManagerInterface $entityManager): Response
    {
        $this->assertCsrf($request);
        $board = $this->findBoard($id, $repository, ClassBoardVoter::MANAGE);
        $drawings->forgetAll($board);
        $entityManager->remove($board);
        $entityManager->flush();

        $this->addFlash('success', 'classBoardDeletedFlashMessage');

        return $this->redirectToRoute('app_class_board_index');
    }

    private function assertCsrf(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }
}
