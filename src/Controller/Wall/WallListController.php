<?php

declare(strict_types=1);

namespace App\Controller\Wall;

use App\Attribute\RequiresFeature;
use App\Entity\Wall;
use App\Enum\Feature;
use App\Security\Voter\WallVoter;
use App\Service\JsonRequestPayload;
use App\Service\Wall\WallAccess;
use App\Service\Wall\WallCopier;
use App\Service\Wall\WallRefusal;
use App\Service\Wall\WallResponder;
use App\Service\Wall\WallWriter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The lists of a wall - the `⋯` menu of the handoff's screen 3 and « + Ajouter une liste ». Each
 * gesture is a column of the rights grid (design/validated/collaborative-walls-v2.md §4.2):
 * adding, duplicating or copying a list here is « Listes · créer », renaming and recolouring
 * « Listes · modifier », deleting and moving to another wall « Listes · supprimer ». Locking a list
 * is the creator's alone.
 */
#[RequiresFeature(Feature::Walls)]
#[IsGranted(new Expression(WallAccess::ELIGIBLE_EXPRESSION), statusCode: 404)]
class WallListController extends AbstractController
{
    use WallControllerTrait;

    #[Route(path: '/walls/{id}/lists', name: 'app_wall_list_add', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function add(int $id, Request $request, EntityManagerInterface $entityManager, WallWriter $writer, WallResponder $responder): JsonResponse
    {
        $this->assertCsrf($request);
        $wall = $this->wall($id, $entityManager, WallVoter::ADD_LIST);

        try {
            $writer->addList($wall, JsonRequestPayload::fromRequest($request)->string('title'), $this->actor());
        } catch (WallRefusal $refusal) {
            return $responder->refusal($refusal);
        }
        $responder->commit($wall);

        return $responder->state($wall, $this->currentUser(), $request);
    }

    #[Route(path: '/walls/lists/{id}/rename', name: 'app_wall_list_rename', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function rename(int $id, Request $request, EntityManagerInterface $entityManager, WallWriter $writer, WallResponder $responder): JsonResponse
    {
        $this->assertCsrf($request);
        $list = $this->wallList($id, $entityManager);

        try {
            $writer->renameList($list, JsonRequestPayload::fromRequest($request)->string('title'), $this->actor());
        } catch (WallRefusal $refusal) {
            return $responder->refusal($refusal);
        }
        $responder->commit($list->getWall());

        return $responder->state($list->getWall(), $this->currentUser(), $request);
    }

    // The seven swatches and the free picker write the same way: one colour, `#rrggbb`.
    #[Route(path: '/walls/lists/{id}/color', name: 'app_wall_list_color', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function color(int $id, Request $request, EntityManagerInterface $entityManager, WallWriter $writer, WallResponder $responder): JsonResponse
    {
        $this->assertCsrf($request);
        $list = $this->wallList($id, $entityManager);

        try {
            $writer->colorList($list, JsonRequestPayload::fromRequest($request)->string('color'), $this->actor());
        } catch (WallRefusal $refusal) {
            return $responder->refusal($refusal);
        }
        $responder->commit($list->getWall());

        return $responder->state($list->getWall(), $this->currentUser(), $request);
    }

    #[Route(path: '/walls/lists/{id}/duplicate', name: 'app_wall_list_duplicate', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function duplicate(int $id, Request $request, EntityManagerInterface $entityManager, WallCopier $copier, WallResponder $responder): JsonResponse
    {
        $this->assertCsrf($request);
        $list = $this->wallList($id, $entityManager, WallVoter::ADD_LIST);

        $copier->duplicateList($list, $this->actor());
        $responder->commit($list->getWall());

        return $responder->state($list->getWall(), $this->currentUser(), $request);
    }

    #[Route(path: '/walls/lists/{id}/delete', name: 'app_wall_list_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(int $id, Request $request, EntityManagerInterface $entityManager, WallWriter $writer, WallResponder $responder): JsonResponse
    {
        $this->assertCsrf($request);
        $list = $this->wallList($id, $entityManager, WallVoter::LIST_DELETE);
        $wall = $list->getWall();

        $writer->deleteList($list, $this->actor());
        $responder->commit($wall);

        return $responder->state($wall, $this->currentUser(), $request);
    }

    // « Copier la liste vers… » and its « Déplacer » twin: the list and every card of it, to the
    // end of a wall this person may add a list on. Moving deletes it here: « Listes · supprimer ».
    #[Route(path: '/walls/lists/{id}/transfer', name: 'app_wall_list_transfer', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function transfer(int $id, Request $request, EntityManagerInterface $entityManager, WallCopier $copier, WallResponder $responder, TranslatorInterface $translator): JsonResponse
    {
        $this->assertCsrf($request);
        $payload = JsonRequestPayload::fromRequest($request);
        $moving = 'move' === $payload->string('mode');
        $list = $this->wallList($id, $entityManager, $moving ? WallVoter::LIST_DELETE : WallVoter::VIEW);
        $source = $list->getWall();
        $target = $this->wall((int) $payload->int('wall', 0), $entityManager, WallVoter::ADD_LIST);

        if ($moving) {
            $copier->moveList($list, $target, $this->actor());
        } else {
            $copier->copyList($list, $target, $this->actor());
        }
        $responder->commit(...$this->distinct($source, $target));

        return $responder->state($source, $this->currentUser(), $request, ['toast' => [
            'message' => $translator->trans($moving ? 'wallListMovedToast' : 'wallListCopiedToast', ['%wall%' => $target->getTitle()]),
            'url' => $this->generateUrl('app_wall_show', ['id' => $target->getId()]),
        ]]);
    }

    // « Verrouiller / Déverrouiller »: the list in « lecture seule » for everybody but the creator.
    #[Route(path: '/walls/lists/{id}/lock', name: 'app_wall_list_lock', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function lock(int $id, Request $request, EntityManagerInterface $entityManager, WallWriter $writer, WallResponder $responder): JsonResponse
    {
        $this->assertCsrf($request);
        $list = $this->wallList($id, $entityManager, WallVoter::OWN);

        $writer->lockList($list, JsonRequestPayload::fromRequest($request)->bool('locked'), $this->actor());
        $responder->commit($list->getWall());

        return $responder->state($list->getWall(), $this->currentUser(), $request);
    }

    /** @return list<Wall> */
    private function distinct(Wall $source, Wall $target): array
    {
        return $source === $target ? [$source] : [$source, $target];
    }
}
