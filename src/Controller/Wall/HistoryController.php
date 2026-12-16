<?php

declare(strict_types=1);

namespace App\Controller\Wall;

use App\Attribute\RequiresFeature;
use App\Entity\Wall;
use App\Entity\WallEvent;
use App\Entity\WallList;
use App\Enum\Feature;
use App\Enum\WallEventGroup;
use App\Security\Voter\WallVoter;
use App\Service\PostValue;
use App\Service\QueryValue;
use App\Service\Wall\WallAccess;
use App\Service\Wall\WallHistoryView;
use App\Service\Wall\WallRefusal;
use App\Service\Wall\WallResponder;
use App\Service\Wall\WallRestorer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * « Historique » of a wall (design/validated/collaborative-walls-v2.md §7): what was done on it, by
 * whom, and bringing back what was taken away. It is the creator's alone - for anybody else, the
 * teachers who supervise a student's wall and the administrators included, it does not exist.
 */
#[RequiresFeature(Feature::Walls)]
#[IsGranted(new Expression(WallAccess::ELIGIBLE_EXPRESSION), statusCode: 404)]
class HistoryController extends AbstractController
{
    use WallControllerTrait;

    #[Route(path: '/walls/{id}/history', name: 'app_wall_history', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function index(int $id, Request $request, EntityManagerInterface $entityManager, WallHistoryView $view): Response
    {
        $wall = $this->ownWall($id, $entityManager);
        $group = WallEventGroup::tryFrom(QueryValue::string($request, 'about'));
        $person = QueryValue::string($request, 'person');

        return $this->render('wall/history.html.twig', [
            'wall' => $wall,
            'history' => $view->page($wall, $group, '' === $person ? null : $person, QueryValue::int($request, 'page', 1)),
            'groups' => WallEventGroup::cases(),
            'group' => $group,
            'person' => $person,
        ]);
    }

    // A plain form: the page it came from is drawn again, with the line that restored on top.
    #[Route(path: '/walls/{id}/history/{event}/restore', name: 'app_wall_history_restore', methods: ['POST'], requirements: ['id' => '\d+', 'event' => '\d+'])]
    public function restore(int $id, int $event, Request $request, EntityManagerInterface $entityManager, WallRestorer $restorer, WallResponder $responder): Response
    {
        $this->assertCsrf($request);
        $wall = $this->ownWall($id, $entityManager);
        $line = $entityManager->find(WallEvent::class, $event);
        if (null === $line || $line->getWall() !== $wall) {
            throw $this->createNotFoundException();
        }

        try {
            $restorer->restore($line, $this->actor(), $entityManager->find(WallList::class, PostValue::int($request, 'list')));
            $responder->commit($wall);
            $this->addFlash('success', 'wallHistoryRestoredFlashMessage');
        } catch (WallRefusal $refusal) {
            $this->addFlash('danger', $refusal->getMessage());
        }

        return $this->redirectToRoute('app_wall_history', ['id' => $wall->getId()]);
    }

    private function ownWall(int $id, EntityManagerInterface $entityManager): Wall
    {
        $wall = $entityManager->find(Wall::class, $id);
        if (null === $wall || !$this->isGranted(WallVoter::OWN, $wall)) {
            throw $this->createNotFoundException();
        }

        return $wall;
    }
}
