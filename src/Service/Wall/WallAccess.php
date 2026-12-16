<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Entity\User;
use App\Entity\Wall;
use App\Entity\WallCard;
use App\Entity\WallComment;
use App\Entity\WallList;
use App\Enum\WallCardStatus;
use App\Enum\WallGesture;
use App\Enum\WallRole;
use App\Enum\WallWindowState;

/**
 * The single answer to « what may this person do on this collaborative wall »
 * (design/validated/collaborative-walls-v2.md §3 and §4).
 *
 * It gathers the facts and hands them to App\Service\Wall\WallPermissions, which decides:
 *
 * | Somebody is…                                                         | …on the wall |
 * |----------------------------------------------------------------------|--------------|
 * | its creator                                                          | Owner        |
 * | reached by the wall (named, class, option, group, public link) and personnel | Teacher |
 * | reached by the wall and a student                                    | Student      |
 * | reached by the public link only, without an account or with one that is neither | Visitor |
 * | a teacher of the class of a student on a student's wall              | Supervisor   |
 * | anybody else - administrators included                               | nobody       |
 *
 * The three middle rows are the rows of the wall's rights grid; the creator does everything and
 * the supervisor reads everything, the cards awaiting validation included, and writes nothing.
 *
 * Reading also depends on the wall's dates (App\Service\Wall\WallWindow): before the opening, and
 * after a closing set to « Fermé », only the creator and a supervisor open it.
 *
 * Nothing here reads the session: it takes the wall and the person (an account, or a visitor's
 * App\Service\Wall\WallActor), so the whole table is testable on entities built in memory.
 */
class WallAccess
{
    /** The roles that make somebody « personnel » rather than a student or an outside account. */
    public const array STAFF_ROLES = ['ROLE_ADMIN', 'ROLE_TEACHER', 'ROLE_STAFF', 'ROLE_STAFF-LEAD'];

    /** Who may have walls at all: the personnel and the students. Tutors and outside accounts do not. */
    public const array ELIGIBLE_ROLES = [...self::STAFF_ROLES, 'ROLE_STUDENT'];

    /** The same list as an `#[IsGranted]` expression, for the controllers' door. */
    public const string ELIGIBLE_EXPRESSION = 'is_granted("ROLE_TEACHER") or is_granted("ROLE_ADMIN") or is_granted("ROLE_STAFF") or is_granted("ROLE_STAFF-LEAD") or is_granted("ROLE_STUDENT")';

    public function __construct(
        private readonly WallSupervisors $supervisors,
        private readonly WallReach $reach,
        private readonly WallWindow $window,
    ) {
    }

    public static function isStaff(User $user): bool
    {
        return [] !== array_intersect(self::STAFF_ROLES, $user->getRoles());
    }

    public static function isEligible(User $user): bool
    {
        return [] !== array_intersect(self::ELIGIBLE_ROLES, $user->getRoles());
    }

    /** The row of the grid an account reads: personnel first, then student, anybody else a visitor. */
    public static function rowOf(User $user): WallRole
    {
        return match (true) {
            self::isStaff($user) => WallRole::Teacher,
            \in_array('ROLE_STUDENT', $user->getRoles(), true) => WallRole::Student,
            default => WallRole::Visitor,
        };
    }

    /** Who this person is on the wall. Null: the wall does not exist for them, whatever its dates say. */
    public function roleOf(Wall $wall, WallActor|User $actor): ?WallRole
    {
        $actor = self::actor($actor);
        $user = $actor->user;

        if (null !== $user && $wall->isOwnedBy($user)) {
            return WallRole::Owner;
        }

        if (null !== $user && $this->reach->reaches($wall, $user)) {
            if (!self::isEligible($user)) {
                return null;
            }

            // A teacher a student invited is also one who supervises them: outside the dates, the
            // invitation has lapsed and the supervision has not.
            return !$this->windowOf($wall)->isReadable() && $this->supervisors->supervises($wall, $user) ? WallRole::Supervisor : self::rowOf($user);
        }

        if ($this->reach->isPublic($wall)) {
            return null === $user ? WallRole::Visitor : self::rowOf($user);
        }

        return null !== $user && $this->supervisors->supervises($wall, $user) ? WallRole::Supervisor : null;
    }

    public function windowOf(Wall $wall): WallWindowState
    {
        return $this->window->stateAt($wall, new \DateTimeImmutable());
    }

    /** The wall is drawn for this person now: their role, and the dates for anybody but the creator and a supervisor. */
    public function mayView(Wall $wall, WallActor|User $actor): bool
    {
        $role = $this->roleOf($wall, $actor);

        return null !== $role && (\in_array($role, [WallRole::Owner, WallRole::Supervisor], true) || $this->windowOf($wall)->isReadable());
    }

    /**
     * The wall exists for this person and its dates keep it from them: they are told when it opens
     * or that it has closed, rather than that it does not exist.
     */
    public function isOutOfDates(Wall $wall, WallActor|User $actor): bool
    {
        return null !== $this->roleOf($wall, $actor) && !$this->mayView($wall, $actor);
    }

    /** Sharing, rights, locks, dates, history and deletion stay with whoever created the wall. */
    public function mayOwn(Wall $wall, WallActor|User $actor): bool
    {
        return WallRole::Owner === $this->roleOf($wall, $actor);
    }

    /** The settings and the moderation (« Mur · modifier »). */
    public function mayEditWall(Wall $wall, WallActor|User $actor): bool
    {
        return $this->allows($wall, $actor, WallGesture::WallEdit);
    }

    public function mayAddList(Wall $wall, WallActor|User $actor): bool
    {
        return $this->allows($wall, $actor, WallGesture::ListCreate);
    }

    public function mayEditList(WallList $list, WallActor|User $actor): bool
    {
        return $this->allows($list->getWall(), $actor, WallGesture::ListEdit, mine: $list->isWrittenBy(self::actor($actor)), locked: $list->isLocked());
    }

    public function mayDeleteList(WallList $list, WallActor|User $actor): bool
    {
        $actor = self::actor($actor);
        $allMine = true;
        foreach ($list->getCards() as $card) {
            if (!$card->isWrittenBy($actor)) {
                $allMine = false;
                break;
            }
        }

        return $this->allows($list->getWall(), $actor, WallGesture::ListDelete, mine: $list->isWrittenBy($actor), allMine: $allMine, locked: $list->isLocked());
    }

    public function mayAddCard(WallList $list, WallActor|User $actor): bool
    {
        return $this->allows($list->getWall(), $actor, WallGesture::CardCreate, locked: $list->isLocked());
    }

    /** May this person add a card on at least one list of the wall - « + Carte », a copy's destination. */
    public function mayAddCardSomewhere(Wall $wall, WallActor|User $actor): bool
    {
        foreach ($wall->getLists() as $list) {
            if ($this->mayAddCard($list, $actor)) {
                return true;
            }
        }

        return false;
    }

    /** A card moved within its wall may land in any list but a locked one (the creator excepted). */
    public function mayReceiveCard(WallList $list, WallActor|User $actor): bool
    {
        return !$list->isLocked() || $this->mayOwn($list->getWall(), $actor);
    }

    /**
     * The state a card this person writes on this wall starts in - also asked for a card that
     * arrives from another wall, which is moderated by the wall it lands on, not the one it left.
     */
    public function statusOfNewCard(Wall $wall, WallActor|User $actor): WallCardStatus
    {
        return $wall->isModerated() && !$this->mayEditWall($wall, $actor) ? WallCardStatus::Pending : WallCardStatus::Published;
    }

    public function maySeeCard(WallCard $card, WallActor|User $actor): bool
    {
        $actor = self::actor($actor);
        $wall = $card->getWall();
        if (!$this->mayView($wall, $actor)) {
            return false;
        }

        $role = $this->roleOf($wall, $actor);

        return !$card->isPending() || \in_array($role, [WallRole::Owner, WallRole::Supervisor], true)
            || $card->isWrittenBy($actor) || $this->mayEditWall($wall, $actor);
    }

    /** Changing what a card holds, ticking it, moving it within its wall. */
    public function mayEditCard(WallCard $card, WallActor|User $actor): bool
    {
        return $this->cardGesture($card, $actor, WallGesture::CardEdit);
    }

    /** Deleting a card, or moving it to another wall. */
    public function mayDeleteCard(WallCard $card, WallActor|User $actor): bool
    {
        return $this->cardGesture($card, $actor, WallGesture::CardDelete);
    }

    public function mayComment(WallCard $card, WallActor|User $actor): bool
    {
        return $this->maySeeCard($card, $actor) && $this->allows($card->getWall(), $actor, WallGesture::Comment);
    }

    /** One's own comment while one may comment; anybody's for whoever runs the wall. */
    public function mayDeleteComment(WallComment $comment, WallActor|User $actor): bool
    {
        $card = $comment->getCard();
        if (!$this->maySeeCard($card, $actor)) {
            return false;
        }

        return ($comment->isWrittenBy(self::actor($actor)) && $this->mayComment($card, $actor)) || $this->mayEditWall($card->getWall(), $actor);
    }

    private function cardGesture(WallCard $card, WallActor|User $actor, WallGesture $gesture): bool
    {
        $actor = self::actor($actor);

        return $this->maySeeCard($card, $actor) && $this->allows(
            $card->getWall(),
            $actor,
            $gesture,
            mine: $card->isWrittenBy($actor),
            locked: $card->getList()->isLocked(),
            pending: $card->isPending(),
        );
    }

    private function allows(Wall $wall, WallActor|User $actor, WallGesture $gesture, bool $mine = false, bool $allMine = false, bool $locked = false, bool $pending = false): bool
    {
        $role = $this->roleOf($wall, $actor);
        if (null === $role) {
            return false;
        }

        $rights = $wall->getRights();
        if (!$this->reach->isPublic($wall)) {
            $rights = $rights->withoutVisitors();
        }

        return WallPermissions::allows($role, $gesture, $rights, $mine, $allMine, $locked, $this->windowOf($wall), $pending);
    }

    private static function actor(WallActor|User $actor): WallActor
    {
        return $actor instanceof User ? WallActor::account($actor) : $actor;
    }
}
