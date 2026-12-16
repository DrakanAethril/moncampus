<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Entity\WallCard;
use App\Entity\WallEvent;
use App\Entity\WallList;
use App\Enum\WallEventType;
use App\Repository\WallEventRepository;
use App\Service\JsonRequestPayload;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Undoes a line of a wall's history (design/validated/collaborative-walls-v2.md §7.3): brings back
 * a card or a list that was taken away, or gives a text back what it said before.
 *
 * It decides nothing about who - only the wall's creator reaches it, through HistoryController - and
 * never flushes. A restoration is a change like another: it leaves a line of its own, and what it
 * brought back is not brought back twice.
 */
final class WallRestorer
{
    /** The fields « Revenir à cette version » gives back: what is typed, never a file or a colour. */
    private const array CARD_FIELDS = ['title', 'label', 'text', 'link'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly WallEventRepository $events,
        private readonly WallWriter $writer,
        private readonly WallSnapshots $snapshots,
        private readonly WallJournal $journal,
    ) {
    }

    /**
     * Whether this line has something to give back now. What was already restored is the caller's
     * to know (WallEventRepository::findRestoredIds()), asked once for a whole page.
     */
    public function mayRestore(WallEvent $event): bool
    {
        return $event->getType()->takesACard() || $event->getType()->takesAList() || $this->mayRevert($event);
    }

    /** A card comes back to its own list; with that list gone, the creator says where. */
    public function needsAList(WallEvent $event): bool
    {
        return $event->getType()->takesACard() && null === $this->listOf($event);
    }

    /** @param ?WallList $target where a card goes when its own list is gone */
    public function restore(WallEvent $event, WallActor $actor, ?WallList $target = null): void
    {
        if (!$this->mayRestore($event) || [] !== $this->events->findRestoredIds([$event])) {
            throw new WallRefusal('wallHistoryNothingToRestoreMessage');
        }

        match (true) {
            $event->getType()->takesACard() => $this->restoreCard($event, $actor, $target),
            $event->getType()->takesAList() => $this->restoreList($event, $actor),
            default => $this->revert($event, $actor),
        };
    }

    private function restoreCard(WallEvent $event, WallActor $actor, ?WallList $target): void
    {
        $wall = $event->getWall();
        $list = $this->listOf($event) ?? $target;
        if (null === $list || $list->getWall() !== $wall) {
            throw new WallRefusal('wallHistoryChooseListMessage');
        }

        $first = null;
        foreach ($list->getCards() as $other) {
            if (null === $first || $other->getPosition() < $first->getPosition()) {
                $first = $other;
            }
        }
        $card = $this->snapshots->restoreCard($event->getData(), $list);
        $this->writer->place($list, $card, $first);
        $this->journal->record($wall, $actor, WallEventType::CardRestored, $list, $card, ['list' => $list->getTitle()])->restoring($event);
    }

    private function restoreList(WallEvent $event, WallActor $actor): void
    {
        $wall = $event->getWall();
        $list = $this->snapshots->restoreList($event->getData(), $wall, $this->writer->nextListPosition($wall));
        $this->journal->record($wall, $actor, WallEventType::ListRestored, $list)->restoring($event);
    }

    private function revert(WallEvent $event, WallActor $actor): void
    {
        $data = JsonRequestPayload::fromArray($event->getData());
        if (WallEventType::ListChanged === $event->getType()) {
            $list = $this->listOf($event);
            \assert(null !== $list);
            $this->writer->renameList($list, $data->string('before'), $actor);

            return;
        }

        $card = $this->cardOf($event);
        \assert(null !== $card);
        $before = $data->object('before');
        $this->writer->updateCard($card, JsonRequestPayload::fromArray(match ($event->getField()) {
            'label' => ['label' => $before->string('text'), 'labelTone' => $before->string('tone')],
            'link' => ['linkUrl' => $before->string('url'), 'linkTitle' => $before->string('title')],
            default => [(string) $event->getField() => $data->string('before')],
        }), $actor);
    }

    private function mayRevert(WallEvent $event): bool
    {
        return match ($event->getType()) {
            WallEventType::CardChanged => \in_array($event->getField(), self::CARD_FIELDS, true) && null !== $this->cardOf($event),
            WallEventType::ListChanged => 'title' === $event->getField() && null !== $this->listOf($event),
            default => false,
        };
    }

    private function listOf(WallEvent $event): ?WallList
    {
        $list = null === $event->getListId() ? null : $this->entityManager->find(WallList::class, $event->getListId());

        return $list?->getWall() === $event->getWall() ? $list : null;
    }

    private function cardOf(WallEvent $event): ?WallCard
    {
        $card = null === $event->getCardId() ? null : $this->entityManager->find(WallCard::class, $event->getCardId());

        return $card?->getWall() === $event->getWall() ? $card : null;
    }
}
