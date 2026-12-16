<?php

declare(strict_types=1);

namespace App\Enum;

/** What a line of a wall's history is about - the filter of the screen. */
enum WallEventGroup: string
{
    case Wall = 'wall';
    case Sharing = 'sharing';
    case Lists = 'lists';
    case Cards = 'cards';
    case Comments = 'comments';

    public function labelKey(): string
    {
        return match ($this) {
            self::Wall => 'wallHistoryWallGroupLabel',
            self::Sharing => 'wallHistorySharingGroupLabel',
            self::Lists => 'wallHistoryListsGroupLabel',
            self::Cards => 'wallHistoryCardsGroupLabel',
            self::Comments => 'wallHistoryCommentsGroupLabel',
        };
    }

    /** @return list<WallEventType> */
    public function types(): array
    {
        return array_values(array_filter(WallEventType::cases(), fn (WallEventType $type): bool => $type->group() === $this));
    }
}
