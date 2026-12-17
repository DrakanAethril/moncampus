<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Entity\Wall;
use App\Entity\WallCard;
use App\Entity\WallList;
use App\Enum\WallCardStatus;
use App\Enum\WallEventType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * « Copier vers… », « Déplacer vers… » and « Dupliquer », for a card and for a whole list.
 *
 * A copy is a new row holding everything the card says - label, text, link, checklist as ticked -
 * and **copies of its picture and its file**, never the same objects. It keeps its author, and
 * leaves the comments behind: they are a conversation about the card they were written under. A
 * move is the same row somewhere else, comments included - and, on another wall, with objects of its
 * own: the wall it leaves keeps the ones its history may bring the card back with.
 *
 * What arrives on a wall is moderated by that wall: a card lands awaiting validation when the wall
 * asks whoever brings it for one - and a card that was still waiting where it came from is never
 * published by being copied.
 *
 * Like App\Service\Wall\WallWriter it decides nothing about who may, and never flushes.
 */
final class WallCopier
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly WallAccess $access,
        private readonly WallFiles $files,
        private readonly WallWriter $writer,
        private readonly WallJournal $journal,
        private readonly WallSnapshots $snapshots,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** « Dupliquer »: right under the original, in the same list. */
    public function duplicateCard(WallCard $card, WallActor $actor): WallCard
    {
        $copy = $this->cloneInto($card, $card->getList(), $actor);
        $copy->setTitle($this->copyTitle($card->getTitle(), WallWriter::TITLE_MAX));
        $this->writer->place($card->getList(), $copy, $this->nextAfter($card));
        $this->journal->record($card->getWall(), $actor, WallEventType::CardDuplicated, $copy->getList(), $copy, ['list' => $copy->getList()->getTitle()]);

        return $copy;
    }

    /** « Copier vers… »: at the foot of the list chosen, on this wall or another. */
    public function copyCard(WallCard $card, WallList $target, WallActor $actor): WallCard
    {
        $copy = $this->cloneInto($card, $target, $actor);
        $this->writer->place($target, $copy);
        $this->journal->record($target->getWall(), $actor, $target->getWall() === $card->getWall() ? WallEventType::CardDuplicated : WallEventType::CardArrived, $target, $copy, ['list' => $target->getTitle()]);

        return $copy;
    }

    /** « Déplacer vers… »: the card itself, to the foot of the list chosen. */
    public function moveCard(WallCard $card, WallList $target, WallActor $actor): void
    {
        $source = $card->getList();
        if ($source === $target) {
            return;
        }

        $rank = $card->getPosition();
        $leaving = $source->getWall() !== $target->getWall();
        if ($leaving) {
            $this->journal->record($source->getWall(), $actor, WallEventType::CardLeft, $source, $card, $this->snapshots->ofCard($card), WallSnapshots::keysOfCard($card));
            $card->setStatus($this->arrivingStatus($card, $target->getWall(), $actor));
            $this->takeObjects($card, $card);
        }

        $card->setList($target);
        $this->writer->place($target, $card);
        $this->writer->renumber($source);
        if ($leaving) {
            $this->journal->record($target->getWall(), $actor, WallEventType::CardArrived, $target, $card, ['list' => $target->getTitle()]);
        } else {
            $this->writer->journalMove($card, $source, $rank, $actor);
        }
    }

    /** « Dupliquer la liste »: right after the original, on the same wall. */
    public function duplicateList(WallList $list, WallActor $actor): WallList
    {
        $wall = $list->getWall();
        foreach ($wall->getLists() as $other) {
            if ($other->getPosition() > $list->getPosition()) {
                $other->setPosition($other->getPosition() + 1);
            }
        }

        $copy = $this->cloneList($list, $wall, $list->getPosition() + 1, $this->copyTitle($list->getTitle(), WallWriter::LIST_TITLE_MAX), $actor);
        $this->journal->record($wall, $actor, WallEventType::ListDuplicated, $copy);

        return $copy;
    }

    /** « Copier la liste vers… »: every card with it, after the last list of the wall chosen. */
    public function copyList(WallList $list, Wall $target, WallActor $actor): WallList
    {
        $copy = $this->cloneList($list, $target, $this->writer->nextListPosition($target), $list->getTitle(), $actor);
        $this->journal->record($target, $actor, $list->getWall() === $target ? WallEventType::ListDuplicated : WallEventType::ListArrived, $copy);

        return $copy;
    }

    public function moveList(WallList $list, Wall $target, WallActor $actor): void
    {
        if ($list->getWall() === $target) {
            return;
        }

        $this->journal->record($list->getWall(), $actor, WallEventType::ListLeft, $list, data: $this->snapshots->ofList($list), fileKeys: WallSnapshots::keysOfList($list));
        foreach ($list->getCards() as $card) {
            $card->setStatus($this->arrivingStatus($card, $target, $actor));
            $this->takeObjects($card, $card);
        }

        $position = $this->writer->nextListPosition($target);
        $list->setWall($target);
        $list->setPosition($position);
        $this->journal->record($target, $actor, WallEventType::ListArrived, $list);
    }

    private function cloneList(WallList $list, Wall $target, int $position, string $title, WallActor $actor): WallList
    {
        $copy = new WallList($target, $title, $position);
        $copy->setWrittenBy($actor);
        $copy->setColor($list->getColor());
        $this->entityManager->persist($copy);

        foreach ($list->getCards() as $card) {
            $this->cloneInto($card, $copy, $actor)->setPosition($card->getPosition());
        }

        return $copy;
    }

    private function cloneInto(WallCard $card, WallList $target, WallActor $actor): WallCard
    {
        $copy = new WallCard($target, $card->getTitle(), $card->getAuthor());
        $copy->copyWrittenByFrom($card);
        $copy->setLabel($card->getLabel(), $card->getLabelShade());
        $copy->setText($card->getText());
        $copy->setLink($card->getLinkUrl(), $card->getLinkTitle());
        $copy->setChecklist($card->getChecklist());
        $copy->setStatus($this->arrivingStatus($card, $target->getWall(), $actor));

        $this->takeObjects($card, $copy);
        $this->entityManager->persist($copy);

        return $copy;
    }

    /** Gives a card objects of its own, holding the bytes of another's - or of its own, when it changes wall. */
    private function takeObjects(WallCard $from, WallCard $to): void
    {
        if (null !== $from->getImageKey()) {
            $to->setImageKey($this->files->duplicate($from->getImageKey()));
        }
        if (null !== $from->getFileKey()) {
            $to->setFile($this->files->duplicate($from->getFileKey()), $from->getFileName(), $from->getFileSize());
        }
    }

    private function arrivingStatus(WallCard $card, Wall $target, WallActor $actor): WallCardStatus
    {
        return $card->isPending() ? WallCardStatus::Pending : $this->access->statusOfNewCard($target, $actor);
    }

    private function nextAfter(WallCard $card): ?WallCard
    {
        $next = null;
        foreach ($card->getList()->getCards() as $other) {
            if ($other->getPosition() > $card->getPosition() && (null === $next || $other->getPosition() < $next->getPosition())) {
                $next = $other;
            }
        }

        return $next;
    }

    private function copyTitle(string $title, int $max): string
    {
        $suffix = ' '.$this->translator->trans('wallCopySuffix');

        return mb_substr($title, 0, $max - mb_strlen($suffix)).$suffix;
    }
}
