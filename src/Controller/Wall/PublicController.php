<?php

declare(strict_types=1);

namespace App\Controller\Wall;

use App\Entity\User;
use App\Entity\Wall;
use App\Entity\WallCard;
use App\Entity\WallComment;
use App\Entity\WallList;
use App\Enum\Feature;
use App\Repository\WallRepository;
use App\Security\FeatureAccess;
use App\Service\JsonRequestPayload;
use App\Service\QuizLive\LiveNickname;
use App\Service\Wall\WallAccess;
use App\Service\Wall\WallActor;
use App\Service\Wall\WallBoardView;
use App\Service\Wall\WallCopier;
use App\Service\Wall\WallGuestToken;
use App\Service\Wall\WallLiveNotifier;
use App\Service\Wall\WallPublicAddress;
use App\Service\Wall\WallReach;
use App\Service\Wall\WallRefusal;
use App\Service\Wall\WallResponder;
use App\Service\Wall\WallWriter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Mercure\Authorization;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A public wall's address, /wall/{code} - what its QR code opens (design/validated/
 * collaborative-walls-v2.md §5). `^/wall(/|$)` is PUBLIC_ACCESS (config/packages/security.yaml).
 *
 * - Somebody who has walls of their own and the feature lit is sent on to the wall itself,
 *   /walls/{id}: a public wall opens to every account, with the row of its role.
 * - Any other account stays here under its own name; a visitor without one reads freely, and gives a
 *   pseudonym at their first writing gesture (WallGuestToken).
 * - Every gesture here is the twin of one of CardController, WallListController or
 *   CommentController, through the same WallAccess, WallWriter and WallCopier. What has no twin
 *   does not exist at this address: copying to another wall, attaching a picture or a file,
 *   validating, projecting, settings.
 *
 * No #[RequiresFeature]: a visitor has no role to read the matrix with. A wall exists here only
 * while it is public and the feature is lit for its creator - else a 404
 * (tests/Functional/FeatureCoverageTest.php names this controller's routes).
 */
#[Route(requirements: ['code' => '[A-Za-z0-9]{4,8}', 'id' => '\d+', 'item' => '[0-9a-f]{8}'])]
class PublicController extends AbstractController
{
    /** The wall's own (WallControllerTrait): the same page controller sends it. */
    private const string CSRF_TOKEN_ID = 'wall';

    public function __construct(
        private readonly WallRepository $walls,
        private readonly WallAccess $access,
        private readonly WallReach $reach,
        private readonly WallWriter $writer,
        private readonly WallCopier $copier,
        private readonly WallResponder $responder,
        private readonly FeatureAccess $features,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'limiter.wall_guest')]
        private readonly RateLimiterFactory $limiter,
    ) {
    }

    /** The address without its code: a page that asks for it, and sends a code it finds on. */
    #[Route(path: '/wall', name: 'app_public_wall_join', methods: ['GET'])]
    public function join(Request $request): Response
    {
        $typed = $request->query->has('code') ? trim($request->query->getString('code')) : null;
        $error = null;
        if (null !== $typed) {
            $code = WallPublicAddress::codeOf($typed);
            $wall = null !== $code ? $this->find($code) : null;
            if (null !== $wall) {
                return $this->redirectToRoute('app_public_wall_show', ['code' => $wall->getPublicCode()]);
            }
            $error = '' === $typed ? 'wallJoinEmptyMessage' : 'wallJoinUnknownMessage';
        }

        return $this->render('wall/public_join.html.twig', [
            'typed' => $typed ?? '',
            'error' => $error,
        ], new Response('', 'wallJoinUnknownMessage' === $error ? Response::HTTP_NOT_FOUND : Response::HTTP_OK));
    }

    #[Route(path: '/wall/{code}', name: 'app_public_wall_show', methods: ['GET'])]
    public function show(string $code, Request $request, WallBoardView $view, WallLiveNotifier $notifier, HubInterface $hub, Authorization $mercureAuthorization): Response
    {
        $wall = $this->wall($code);
        $user = $this->getUser();
        if ($user instanceof User && WallAccess::isEligible($user) && $this->features->isEnabled(Feature::Walls, $user)) {
            return $this->redirectToRoute('app_wall_show', ['id' => $wall->getId()]);
        }

        $actor = $this->actor($request, $wall);
        if (!$this->access->mayView($wall, $actor)) {
            return $this->render('wall/public_out_of_dates.html.twig', ['wall' => $wall, 'window' => $this->access->windowOf($wall)]);
        }

        // As on the wall itself: a comfort, never a condition.
        $live = true;
        try {
            $mercureAuthorization->setCookie($request, [$notifier->topic($wall)], [], [], 'subscriber');
        } catch (\Throwable) {
            $live = false;
        }

        return $this->render('wall/public.html.twig', [
            'wall' => $wall,
            'board' => $view->build($wall, $actor),
            'view' => $wall->getFormat(),
            'needsName' => !$actor->hasName(),
            'mercurePublicUrl' => $live ? $hub->getPublicUrl() : '',
            'topic' => $notifier->topic($wall),
        ]);
    }

    #[Route(path: '/wall/{code}/state', name: 'app_public_wall_state', methods: ['GET'])]
    public function state(string $code, Request $request): JsonResponse
    {
        $wall = $this->wall($code);
        $actor = $this->actor($request, $wall);
        if (!$this->access->mayView($wall, $actor)) {
            throw $this->createNotFoundException();
        }

        return $this->responder->state($wall, $actor, $request, ['settings' => null]);
    }

    /** The pseudonym, asked once: at the first gesture that writes. */
    #[Route(path: '/wall/{code}/name', name: 'app_public_wall_name', methods: ['POST'])]
    public function name(string $code, Request $request): JsonResponse
    {
        $wall = $this->writable($code, $request);
        $token = WallGuestToken::fromRequest($request, $wall) ?? WallGuestToken::mint();
        $name = LiveNickname::clean(JsonRequestPayload::fromRequest($request)->string('name'));
        // Cut like the pseudonym is: a long name shortened by the rule is still somebody's name.
        $taken = array_map(LiveNickname::clean(...), $this->walls->findAuthorNames($wall, WallGuestToken::hash($token)));
        $refusal = LiveNickname::refusal($name, $taken);
        if (null !== $refusal) {
            return $this->responder->refusal(new WallRefusal(match ($refusal) {
                LiveNickname::TOO_SHORT => 'wallGuestNameTooShortMessage',
                LiveNickname::TAKEN => 'wallGuestNameTakenMessage',
                default => 'wallGuestNameRefusedMessage',
            }));
        }

        $response = new JsonResponse(['name' => $name]);
        $response->headers->setCookie(WallGuestToken::cookie($wall, $token, $name, $request->isSecure()));

        return $response;
    }

    #[Route(path: '/wall/{code}/lists', name: 'app_public_wall_list_add', methods: ['POST'])]
    public function addList(string $code, Request $request): JsonResponse
    {
        return $this->write($code, $request, function (Wall $wall, WallActor $actor, JsonRequestPayload $body): void {
            $this->allow($this->access->mayAddList($wall, $actor));
            $this->writer->addList($wall, $body->string('title'), $actor);
        });
    }

    #[Route(path: '/wall/{code}/lists/{id}/rename', name: 'app_public_wall_list_rename', methods: ['POST'])]
    public function renameList(string $code, int $id, Request $request): JsonResponse
    {
        return $this->write($code, $request, function (Wall $wall, WallActor $actor, JsonRequestPayload $body) use ($id): void {
            $list = $this->list($wall, $id);
            $this->allow($this->access->mayEditList($list, $actor));
            $this->writer->renameList($list, $body->string('title'), $actor);
        });
    }

    #[Route(path: '/wall/{code}/lists/{id}/color', name: 'app_public_wall_list_color', methods: ['POST'])]
    public function colorList(string $code, int $id, Request $request): JsonResponse
    {
        return $this->write($code, $request, function (Wall $wall, WallActor $actor, JsonRequestPayload $body) use ($id): void {
            $list = $this->list($wall, $id);
            $this->allow($this->access->mayEditList($list, $actor));
            $this->writer->colorList($list, $body->string('color'), $actor);
        });
    }

    #[Route(path: '/wall/{code}/lists/{id}/duplicate', name: 'app_public_wall_list_duplicate', methods: ['POST'])]
    public function duplicateList(string $code, int $id, Request $request): JsonResponse
    {
        return $this->write($code, $request, function (Wall $wall, WallActor $actor) use ($id): void {
            $this->allow($this->access->mayAddList($wall, $actor));
            $this->copier->duplicateList($this->list($wall, $id), $actor);
        });
    }

    #[Route(path: '/wall/{code}/lists/{id}/delete', name: 'app_public_wall_list_delete', methods: ['POST'])]
    public function deleteList(string $code, int $id, Request $request): JsonResponse
    {
        return $this->write($code, $request, function (Wall $wall, WallActor $actor) use ($id): void {
            $list = $this->list($wall, $id);
            $this->allow($this->access->mayDeleteList($list, $actor));
            $this->writer->deleteList($list, $actor);
        });
    }

    #[Route(path: '/wall/{code}/lists/{id}/cards', name: 'app_public_wall_card_add', methods: ['POST'])]
    public function addCard(string $code, int $id, Request $request): JsonResponse
    {
        return $this->write($code, $request, function (Wall $wall, WallActor $actor, JsonRequestPayload $body) use ($id): void {
            $list = $this->list($wall, $id);
            $this->allow($this->access->mayAddCard($list, $actor));
            $this->writer->addCard($list, $actor, $body->string('title'));
        });
    }

    // Text, label, link: a picture or a file may be taken off a card here, never put on one - the
    // account that stages an upload is what this address does not ask for.
    #[Route(path: '/wall/{code}/cards/{id}', name: 'app_public_wall_card_update', methods: ['POST'])]
    public function updateCard(string $code, int $id, Request $request): JsonResponse
    {
        return $this->write($code, $request, function (Wall $wall, WallActor $actor, JsonRequestPayload $body) use ($id): void {
            $card = $this->card($wall, $id, $actor);
            $this->allow($this->access->mayEditCard($card, $actor));
            if ('' !== $body->string('image') || '' !== $body->string('file')) {
                throw new WallRefusal('wallGuestNoFileMessage');
            }
            $this->writer->updateCard($card, $body, $actor);
        });
    }

    #[Route(path: '/wall/{code}/cards/{id}/move', name: 'app_public_wall_card_move', methods: ['POST'])]
    public function moveCard(string $code, int $id, Request $request): JsonResponse
    {
        return $this->write($code, $request, function (Wall $wall, WallActor $actor, JsonRequestPayload $body) use ($id): void {
            $card = $this->card($wall, $id, $actor);
            $this->allow($this->access->mayEditCard($card, $actor));
            $list = $this->list($wall, $body->int('list', 0) ?? 0);
            if (!$this->access->mayReceiveCard($list, $actor)) {
                throw new WallRefusal('wallListLockedMessage');
            }
            $before = $body->int('before');
            $this->writer->moveCard($card, $list, null === $before ? null : $this->card($wall, $before, $actor), $actor);
        });
    }

    #[Route(path: '/wall/{code}/cards/{id}/duplicate', name: 'app_public_wall_card_duplicate', methods: ['POST'])]
    public function duplicateCard(string $code, int $id, Request $request): JsonResponse
    {
        return $this->write($code, $request, function (Wall $wall, WallActor $actor) use ($id): void {
            $card = $this->card($wall, $id, $actor);
            $this->allow($this->access->mayAddCard($card->getList(), $actor));
            $this->copier->duplicateCard($card, $actor);
        });
    }

    #[Route(path: '/wall/{code}/cards/{id}/delete', name: 'app_public_wall_card_delete', methods: ['POST'])]
    public function deleteCard(string $code, int $id, Request $request): JsonResponse
    {
        return $this->write($code, $request, function (Wall $wall, WallActor $actor) use ($id): void {
            $card = $this->card($wall, $id, $actor);
            $this->allow($this->access->mayDeleteCard($card, $actor));
            $this->writer->deleteCard($card, $actor);
        });
    }

    #[Route(path: '/wall/{code}/cards/{id}/checklist', name: 'app_public_wall_card_checklist_add', methods: ['POST'])]
    public function addChecklistItem(string $code, int $id, Request $request): JsonResponse
    {
        return $this->write($code, $request, function (Wall $wall, WallActor $actor, JsonRequestPayload $body) use ($id): void {
            $card = $this->card($wall, $id, $actor);
            $this->allow($this->access->mayEditCard($card, $actor));
            $this->writer->addChecklistItem($card, $body->string('text'), $actor);
        });
    }

    #[Route(path: '/wall/{code}/cards/{id}/checklist/{item}/toggle', name: 'app_public_wall_card_checklist_toggle', methods: ['POST'])]
    public function toggleChecklistItem(string $code, int $id, string $item, Request $request): JsonResponse
    {
        return $this->write($code, $request, function (Wall $wall, WallActor $actor) use ($id, $item): void {
            $card = $this->card($wall, $id, $actor);
            $this->allow($this->access->mayEditCard($card, $actor));
            $this->writer->toggleChecklistItem($card, $item, $actor);
        });
    }

    #[Route(path: '/wall/{code}/cards/{id}/checklist/{item}/delete', name: 'app_public_wall_card_checklist_delete', methods: ['POST'])]
    public function removeChecklistItem(string $code, int $id, string $item, Request $request): JsonResponse
    {
        return $this->write($code, $request, function (Wall $wall, WallActor $actor) use ($id, $item): void {
            $card = $this->card($wall, $id, $actor);
            $this->allow($this->access->mayEditCard($card, $actor));
            $this->writer->removeChecklistItem($card, $item, $actor);
        });
    }

    #[Route(path: '/wall/{code}/cards/{id}/comments', name: 'app_public_wall_comment_add', methods: ['POST'])]
    public function addComment(string $code, int $id, Request $request): JsonResponse
    {
        return $this->write($code, $request, function (Wall $wall, WallActor $actor, JsonRequestPayload $body) use ($id): void {
            $card = $this->card($wall, $id, $actor);
            $this->allow($this->access->mayComment($card, $actor));
            $this->writer->comment($card, $actor, $body->string('text'));
        });
    }

    #[Route(path: '/wall/{code}/comments/{id}/delete', name: 'app_public_wall_comment_delete', methods: ['POST'])]
    public function deleteComment(string $code, int $id, Request $request): JsonResponse
    {
        return $this->write($code, $request, function (Wall $wall, WallActor $actor) use ($id): void {
            $comment = $this->entityManager->find(WallComment::class, $id);
            if (null === $comment || $comment->getCard()->getWall() !== $wall || !$this->access->maySeeCard($comment->getCard(), $actor)) {
                throw $this->createNotFoundException();
            }
            $this->allow($this->access->mayDeleteComment($comment, $actor));
            $this->writer->deleteComment($comment, $actor);
        });
    }

    /**
     * One gesture: the wall open to this person, their name, what they ask, then the wall as they
     * now read it.
     *
     * @param \Closure(Wall, WallActor, JsonRequestPayload): void $gesture
     */
    private function write(string $code, Request $request, \Closure $gesture): JsonResponse
    {
        $wall = $this->writable($code, $request);
        $actor = $this->actor($request, $wall);

        try {
            if (!$actor->hasName()) {
                throw new WallRefusal('wallGuestNameRequiredMessage');
            }
            $gesture($wall, $actor, JsonRequestPayload::fromRequest($request));
        } catch (WallRefusal $refusal) {
            return $this->responder->refusal($refusal);
        }
        $this->responder->commit($wall);

        return $this->responder->state($wall, $actor, $request, ['settings' => null]);
    }

    /** The wall, for somebody about to write on it: their token, their dates, and a ceiling per address. */
    private function writable(string $code, Request $request): Wall
    {
        $wall = $this->wall($code);
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->headers->get('X-CSRF-Token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
        if (!$this->access->mayView($wall, $this->actor($request, $wall))) {
            throw $this->createNotFoundException();
        }
        // Against a script: losing the cookie is a new visitor, the address is not. Far above what
        // a class behind one address writes.
        if (!$this->getUser() instanceof User && !$this->limiter->create('ip:'.$request->getClientIp())->consume()->isAccepted()) {
            throw new TooManyRequestsHttpException();
        }

        return $wall;
    }

    /** A public wall of this code, whose creator has the feature lit - or a 404. */
    private function wall(string $code): Wall
    {
        return $this->find($code) ?? throw $this->createNotFoundException();
    }

    private function find(string $code): ?Wall
    {
        $wall = $this->walls->findOneByPublicCode($code);

        return null !== $wall && $this->reach->isPublic($wall) && $this->features->isEnabled(Feature::Walls, $wall->getOwner()) ? $wall : null;
    }

    private function actor(Request $request, Wall $wall): WallActor
    {
        $user = $this->getUser();

        return $user instanceof User ? WallActor::account($user) : WallGuestToken::actor($request, $wall);
    }

    private function list(Wall $wall, int $id): WallList
    {
        $list = $this->entityManager->find(WallList::class, $id);

        return null !== $list && $list->getWall() === $wall ? $list : throw $this->createNotFoundException();
    }

    private function card(Wall $wall, int $id, WallActor $actor): WallCard
    {
        $card = $this->entityManager->find(WallCard::class, $id);

        return null !== $card && $card->getWall() === $wall && $this->access->maySeeCard($card, $actor) ? $card : throw $this->createNotFoundException();
    }

    // Never an AccessDeniedException: to a visitor the firewall would answer it with the login page.
    private function allow(bool $allowed): void
    {
        if (!$allowed) {
            throw new AccessDeniedHttpException();
        }
    }
}
