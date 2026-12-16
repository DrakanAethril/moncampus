<?php

declare(strict_types=1);

namespace App\Controller\Wall;

use App\Attribute\RequiresFeature;
use App\Entity\WallCard;
use App\Entity\WallList;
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
 * The cards of a wall (design/design_handoff_murs_collaboratifs, screens 3 to 5): adding one,
 * changing what it holds, dragging it, ticking its checklist, validating it, and the three
 * « Actions » of the open card - copy, move, duplicate - plus its deletion.
 *
 * Who may do what is the wall's rights grid, read by App\Service\Wall\WallAccess
 * (design/validated/collaborative-walls-v2.md §4): changing, ticking and moving within the wall
 * are « Cartes · modifier » (WallVoter::CARD_EDIT); deleting and moving to another wall
 * « Cartes · supprimer » (CARD_DELETE); duplicating and copying here « Cartes · créer » on the
 * list it lands in (LIST_ADD_CARD); validating « Mur · modifier » (EDIT).
 */
#[RequiresFeature(Feature::Walls)]
#[IsGranted(new Expression(WallAccess::ELIGIBLE_EXPRESSION), statusCode: 404)]
class CardController extends AbstractController
{
    use WallControllerTrait;

    #[Route(path: '/walls/lists/{id}/cards', name: 'app_wall_card_add', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function add(int $id, Request $request, EntityManagerInterface $entityManager, WallWriter $writer, WallResponder $responder): JsonResponse
    {
        $this->assertCsrf($request);
        $list = $this->wallList($id, $entityManager, WallVoter::LIST_ADD_CARD);

        try {
            $writer->addCard($list, $this->actor(), JsonRequestPayload::fromRequest($request)->string('title'));
        } catch (WallRefusal $refusal) {
            return $responder->refusal($refusal);
        }
        $responder->commit($list->getWall());

        return $responder->state($list->getWall(), $this->currentUser(), $request);
    }

    // Writes the fields the page names and no other - a title, a text, a link, a label, a picture
    // or a file handed over as the token `/uploads/stage` answered.
    #[Route(path: '/walls/cards/{id}', name: 'app_wall_card_update', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function update(int $id, Request $request, EntityManagerInterface $entityManager, WallWriter $writer, WallResponder $responder): JsonResponse
    {
        $this->assertCsrf($request);
        $card = $this->card($id, $entityManager, WallVoter::CARD_EDIT);

        try {
            $writer->updateCard($card, JsonRequestPayload::fromRequest($request), $this->actor());
        } catch (WallRefusal $refusal) {
            return $responder->refusal($refusal);
        }
        $responder->commit($card->getWall());

        return $responder->state($card->getWall(), $this->currentUser(), $request);
    }

    // The drop of a drag: the list it lands in, and the card it lands before (none: at the foot).
    #[Route(path: '/walls/cards/{id}/move', name: 'app_wall_card_move', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function move(int $id, Request $request, EntityManagerInterface $entityManager, WallWriter $writer, WallResponder $responder): JsonResponse
    {
        $this->assertCsrf($request);
        $card = $this->card($id, $entityManager, WallVoter::CARD_EDIT);
        $payload = JsonRequestPayload::fromRequest($request);
        $list = $entityManager->find(WallList::class, (int) $payload->int('list', 0));
        $before = null === $payload->int('before') ? null : $entityManager->find(WallCard::class, (int) $payload->int('before'));

        try {
            if (null === $list || (null !== $payload->int('before') && null === $before)) {
                throw new WallRefusal('wallInvalidRequestMessage');
            }
            if ($list->getWall() === $card->getWall() && !$this->isGranted(WallVoter::LIST_RECEIVE_CARD, $list)) {
                throw new WallRefusal('wallListLockedMessage');
            }
            $writer->moveCard($card, $list, $before, $this->actor());
        } catch (WallRefusal $refusal) {
            return $responder->refusal($refusal);
        }
        $responder->commit($card->getWall());

        return $responder->state($card->getWall(), $this->currentUser(), $request);
    }

    #[Route(path: '/walls/cards/{id}/delete', name: 'app_wall_card_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(int $id, Request $request, EntityManagerInterface $entityManager, WallWriter $writer, WallResponder $responder): JsonResponse
    {
        $this->assertCsrf($request);
        $card = $this->card($id, $entityManager, WallVoter::CARD_DELETE);
        $wall = $card->getWall();

        $writer->deleteCard($card, $this->actor());
        $responder->commit($wall);

        return $responder->state($wall, $this->currentUser(), $request);
    }

    #[Route(path: '/walls/cards/{id}/duplicate', name: 'app_wall_card_duplicate', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function duplicate(int $id, Request $request, EntityManagerInterface $entityManager, WallCopier $copier, WallResponder $responder, TranslatorInterface $translator): JsonResponse
    {
        $this->assertCsrf($request);
        $card = $this->card($id, $entityManager);
        $this->denyAccessUnlessGranted(WallVoter::LIST_ADD_CARD, $card->getList());

        $copier->duplicateCard($card, $this->actor());
        $responder->commit($card->getWall());

        return $responder->state($card->getWall(), $this->currentUser(), $request, ['toast' => ['message' => $translator->trans('wallCardDuplicatedToast')]]);
    }

    /**
     * « Copier vers… » / « Déplacer vers… »: to the foot of a list, on this wall or on another.
     * A copy is reading the card and adding one where it lands; a move within the wall is changing
     * the card (into a list that is not locked), a move to another wall is deleting it here and
     * adding it there - and it is the wall it lands on which decides whether it arrives awaiting
     * validation.
     */
    #[Route(path: '/walls/cards/{id}/transfer', name: 'app_wall_card_transfer', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function transfer(int $id, Request $request, EntityManagerInterface $entityManager, WallCopier $copier, WallResponder $responder, TranslatorInterface $translator): JsonResponse
    {
        $this->assertCsrf($request);
        $payload = JsonRequestPayload::fromRequest($request);
        $moving = 'move' === $payload->string('mode');

        $card = $this->card($id, $entityManager);
        $source = $card->getWall();
        $target = $this->wallList((int) $payload->int('list', 0), $entityManager, WallVoter::VIEW);
        $within = $target->getWall() === $source;

        if ($moving && $within) {
            $this->denyAccessUnlessGranted(WallVoter::CARD_EDIT, $card);
            $this->denyAccessUnlessGranted(WallVoter::LIST_RECEIVE_CARD, $target);
        } else {
            $this->denyAccessUnlessGranted(WallVoter::LIST_ADD_CARD, $target);
            if ($moving) {
                $this->denyAccessUnlessGranted(WallVoter::CARD_DELETE, $card);
            }
        }

        if ($moving) {
            $copier->moveCard($card, $target, $this->actor());
        } else {
            $copier->copyCard($card, $target, $this->actor());
        }
        $responder->commit(...($source === $target->getWall() ? [$source] : [$source, $target->getWall()]));

        return $responder->state($source, $this->currentUser(), $request, ['toast' => [
            'message' => $translator->trans($moving ? 'wallCardMovedToast' : 'wallCardCopiedToast', ['%wall%' => $target->getWall()->getTitle(), '%list%' => $target->getTitle()]),
            'url' => $this->generateUrl('app_wall_show', ['id' => $target->getWall()->getId()]),
        ]]);
    }

    #[Route(path: '/walls/cards/{id}/approve', name: 'app_wall_card_approve', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function approve(int $id, Request $request, EntityManagerInterface $entityManager, WallWriter $writer, WallResponder $responder): JsonResponse
    {
        $this->assertCsrf($request);
        $card = $this->card($id, $entityManager);
        $this->denyAccessUnlessGranted(WallVoter::EDIT, $card->getWall());

        $writer->approve($card, $this->actor());
        $responder->commit($card->getWall());

        return $responder->state($card->getWall(), $this->currentUser(), $request);
    }

    // « Refuser » removes the card: there is no refused state to come back from.
    #[Route(path: '/walls/cards/{id}/reject', name: 'app_wall_card_reject', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function reject(int $id, Request $request, EntityManagerInterface $entityManager, WallWriter $writer, WallResponder $responder): JsonResponse
    {
        $this->assertCsrf($request);
        $card = $this->card($id, $entityManager);
        $wall = $card->getWall();
        $this->denyAccessUnlessGranted(WallVoter::EDIT, $wall);
        if (!$card->isPending()) {
            throw $this->createNotFoundException();
        }

        $writer->reject($card, $this->actor());
        $responder->commit($wall);

        return $responder->state($wall, $this->currentUser(), $request);
    }

    #[Route(path: '/walls/cards/{id}/checklist', name: 'app_wall_card_checklist_add', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function addChecklistItem(int $id, Request $request, EntityManagerInterface $entityManager, WallWriter $writer, WallResponder $responder): JsonResponse
    {
        $this->assertCsrf($request);
        $card = $this->card($id, $entityManager, WallVoter::CARD_EDIT);

        try {
            $writer->addChecklistItem($card, JsonRequestPayload::fromRequest($request)->string('text'), $this->actor());
        } catch (WallRefusal $refusal) {
            return $responder->refusal($refusal);
        }
        $responder->commit($card->getWall());

        return $responder->state($card->getWall(), $this->currentUser(), $request);
    }

    #[Route(path: '/walls/cards/{id}/checklist/{item}/toggle', name: 'app_wall_card_checklist_toggle', methods: ['POST'], requirements: ['id' => '\d+', 'item' => '[0-9a-f]{8}'])]
    public function toggleChecklistItem(int $id, string $item, Request $request, EntityManagerInterface $entityManager, WallWriter $writer, WallResponder $responder): JsonResponse
    {
        $this->assertCsrf($request);
        $card = $this->card($id, $entityManager, WallVoter::CARD_EDIT);

        $writer->toggleChecklistItem($card, $item, $this->actor());
        $responder->commit($card->getWall());

        return $responder->state($card->getWall(), $this->currentUser(), $request);
    }

    #[Route(path: '/walls/cards/{id}/checklist/{item}/delete', name: 'app_wall_card_checklist_delete', methods: ['POST'], requirements: ['id' => '\d+', 'item' => '[0-9a-f]{8}'])]
    public function removeChecklistItem(int $id, string $item, Request $request, EntityManagerInterface $entityManager, WallWriter $writer, WallResponder $responder): JsonResponse
    {
        $this->assertCsrf($request);
        $card = $this->card($id, $entityManager, WallVoter::CARD_EDIT);

        $writer->removeChecklistItem($card, $item, $this->actor());
        $responder->commit($card->getWall());

        return $responder->state($card->getWall(), $this->currentUser(), $request);
    }
}
