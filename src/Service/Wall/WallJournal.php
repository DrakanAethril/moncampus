<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Entity\Wall;
use App\Entity\WallCard;
use App\Entity\WallEvent;
use App\Entity\WallList;
use App\Enum\WallEventType;
use App\Repository\WallEventRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The one door of a wall's history (design/validated/collaborative-walls-v2.md §7.1). It is called
 * by what writes the wall - App\Service\Wall\WallWriter, WallCopier, WallAudience, WallRestorer -
 * in the same unit of work as the change, and never flushes: a line and what it tells of are
 * saved together or not at all.
 */
final class WallJournal
{
    /** The same field changed again by the same person this soon after is the same change. */
    public const int MERGE_SECONDS = 120;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly WallEventRepository $events,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string>            $fileKeys
     */
    public function record(Wall $wall, WallActor $actor, WallEventType $type, ?WallList $list = null, ?WallCard $card = null, array $data = [], array $fileKeys = []): WallEvent
    {
        $event = new WallEvent(
            $wall,
            $actor,
            $type,
            $card?->getTitle() ?? $list?->getTitle() ?? $wall->getTitle(),
            $list?->getId() ?? $card?->getList()->getId(),
            $card?->getId(),
            data: $data,
            fileKeys: $fileKeys,
        );
        $this->entityManager->persist($event);

        return $event;
    }

    /**
     * A field written: nothing when it says what it said, one line otherwise - the line already
     * there when the same person is still at it. A change undone within that time leaves no line,
     * unless objects were exchanged on the way: those still have to be purged one day.
     *
     * @param list<string> $fileKeys
     */
    public function change(Wall $wall, WallActor $actor, WallEventType $type, string $field, mixed $before, mixed $after, ?WallList $list = null, ?WallCard $card = null, array $fileKeys = []): void
    {
        if ($before === $after) {
            return;
        }

        $subject = $card?->getTitle() ?? $list?->getTitle() ?? $wall->getTitle();
        $listId = $list?->getId() ?? $card?->getList()->getId();
        $last = null === $wall->getId() ? null : $this->events->findLastChange($wall, $type, $field, $listId, $card?->getId(), new \DateTimeImmutable(\sprintf('-%d seconds', self::MERGE_SECONDS)));
        if (null !== $last && $last->isWrittenBy($actor)) {
            if (self::same($last->getData()['before'] ?? null, $after) && [] === $last->getFileKeys() && [] === $fileKeys) {
                $this->entityManager->remove($last);
            } else {
                $last->continueWith($after, $subject, $fileKeys);
            }

            return;
        }

        $this->entityManager->persist(new WallEvent($wall, $actor, $type, $subject, $listId, $card?->getId(), $field, ['before' => $before, 'after' => $after], $fileKeys));
    }

    /** A map loosely: a JSON column hands it back with its keys in another order. */
    private static function same(mixed $a, mixed $b): bool
    {
        return \is_array($a) && \is_array($b) ? $a == $b : $a === $b;
    }
}
