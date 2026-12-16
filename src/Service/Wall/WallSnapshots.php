<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Entity\User;
use App\Entity\Wall;
use App\Entity\WallCard;
use App\Entity\WallComment;
use App\Entity\WallList;
use App\Enum\WallLabelTone;
use App\Service\JsonRequestPayload;
use Doctrine\ORM\EntityManagerInterface;

/**
 * A card or a list as it was the moment it left a wall, and back again: everything it said, who
 * wrote it and when, its checklist as ticked, its comments, and the keys of its picture and its
 * file - which stay in the bucket for as long as the wall does.
 *
 * What comes back is a new row: a new id, and the rest as it was. It is never put on hold by the
 * moderation - only the wall's creator restores.
 *
 * @phpstan-type Snapshot array<string, mixed>
 */
final class WallSnapshots
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /** @return Snapshot */
    public function ofCard(WallCard $card): array
    {
        return [
            'title' => $card->getTitle(),
            'label' => $card->getLabel(),
            'labelTone' => $card->getLabelTone()?->value,
            'text' => $card->getText(),
            'linkUrl' => $card->getLinkUrl(),
            'linkTitle' => $card->getLinkTitle(),
            'imageKey' => $card->getImageKey(),
            'fileKey' => $card->getFileKey(),
            'fileName' => $card->getFileName(),
            'fileSize' => $card->getFileSize(),
            'checklist' => $card->getChecklist(),
            'position' => $card->getPosition(),
            'createdAt' => $card->getCreatedAt()->format(\DATE_ATOM),
            ...$this->authorOf($card),
            'comments' => array_values(array_map(fn (WallComment $comment): array => [
                'text' => $comment->getText(),
                'createdAt' => $comment->getCreatedAt()->format(\DATE_ATOM),
                ...$this->authorOf($comment),
            ], $card->getComments()->toArray())),
        ];
    }

    /** @return Snapshot */
    public function ofList(WallList $list): array
    {
        return [
            'title' => $list->getTitle(),
            'color' => $list->getColor(),
            'locked' => $list->isLocked(),
            ...$this->authorOf($list),
            'cards' => array_values(array_map($this->ofCard(...), $list->getCards()->toArray())),
        ];
    }

    /** @return list<string> */
    public static function keysOfCard(WallCard $card): array
    {
        return array_values(array_filter([$card->getImageKey(), $card->getFileKey()], static fn (?string $key): bool => null !== $key && '' !== $key));
    }

    /** @return list<string> */
    public static function keysOfList(WallList $list): array
    {
        return array_merge(...array_values(array_map(self::keysOfCard(...), $list->getCards()->toArray())));
    }

    /** @param array<array-key, mixed> $snapshot */
    public function restoreCard(array $snapshot, WallList $list): WallCard
    {
        $data = JsonRequestPayload::fromArray($snapshot);
        $card = new WallCard($list, $data->string('title'), null);
        $card->setWrittenBy($this->actorOf($data));
        $card->setLabel(self::nullable($data->string('label')), WallLabelTone::tryFrom($data->string('labelTone')));
        $card->setText(self::nullable($data->string('text')));
        $card->setLink(self::nullable($data->string('linkUrl')), self::nullable($data->string('linkTitle')));
        $card->setImageKey(self::nullable($data->string('imageKey')));
        $card->setFile(self::nullable($data->string('fileKey')), self::nullable($data->string('fileName')), $data->int('fileSize'));
        $card->setChecklist(array_map(static fn (JsonRequestPayload $item): array => [
            'id' => $item->string('id'),
            'text' => $item->string('text'),
            'done' => $item->bool('done'),
        ], $data->objects('checklist')));
        $card->setPosition($data->int('position', 0) ?? 0);
        $card->writtenAt($data->instant('createdAt') ?? new \DateTimeImmutable());
        $this->entityManager->persist($card);

        foreach ($data->objects('comments') as $each) {
            $comment = new WallComment($card, null, $each->string('text'));
            $comment->setWrittenBy($this->actorOf($each));
            $comment->writtenAt($each->instant('createdAt') ?? new \DateTimeImmutable());
            $this->entityManager->persist($comment);
        }

        return $card;
    }

    /** @param array<array-key, mixed> $snapshot */
    public function restoreList(array $snapshot, Wall $wall, int $position): WallList
    {
        $data = JsonRequestPayload::fromArray($snapshot);
        $list = new WallList($wall, $data->string('title'), $position);
        $list->setWrittenBy($this->actorOf($data));
        $list->setColor(self::nullable($data->string('color')));
        $list->setLocked($data->bool('locked'));
        $this->entityManager->persist($list);
        foreach ($data->objects('cards') as $card) {
            $this->restoreCard($card->toArray(), $list);
        }

        return $list;
    }

    /** @return array{authorId: ?int, guestName: ?string, guestTokenHash: ?string} */
    private function authorOf(WallCard|WallList|WallComment $written): array
    {
        return ['authorId' => $written->getAuthor()?->getId(), 'guestName' => $written->getGuestName(), 'guestTokenHash' => $written->getGuestTokenHash()];
    }

    /** Whoever wrote it, if their account is still there - otherwise nobody, as everywhere on a wall. */
    private function actorOf(JsonRequestPayload $data): WallActor
    {
        $hash = self::nullable($data->string('guestTokenHash'));
        if (null !== $hash) {
            return WallActor::guest($hash, self::nullable($data->string('guestName')));
        }

        $id = $data->int('authorId');
        $author = null === $id ? null : $this->entityManager->find(User::class, $id);

        return null === $author ? WallActor::nobody() : WallActor::account($author);
    }

    private static function nullable(string $value): ?string
    {
        return '' === $value ? null : $value;
    }
}
