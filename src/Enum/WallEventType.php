<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What happened on a wall (design/validated/collaborative-walls-v2.md §7.1). The `…Changed` cases
 * name the field they wrote and carry it before and after; the ones that take something away carry
 * all of it, so that it can be brought back.
 */
enum WallEventType: string
{
    case WallCreated = 'wall_created';
    case WallChanged = 'wall_changed';

    case SharingChanged = 'sharing_changed';
    case RightsChanged = 'rights_changed';
    case DatesChanged = 'dates_changed';
    case PublicChanged = 'public_changed';

    case ListCreated = 'list_created';
    case ListDuplicated = 'list_duplicated';
    case ListArrived = 'list_arrived';
    case ListChanged = 'list_changed';
    case ListLeft = 'list_left';
    case ListDeleted = 'list_deleted';
    case ListRestored = 'list_restored';

    case CardCreated = 'card_created';
    case CardDuplicated = 'card_duplicated';
    case CardArrived = 'card_arrived';
    case CardChanged = 'card_changed';
    case CardTicked = 'card_ticked';
    case CardItemAdded = 'card_item_added';
    case CardItemRemoved = 'card_item_removed';
    case CardMoved = 'card_moved';
    case CardApproved = 'card_approved';
    case CardRejected = 'card_rejected';
    case CardLeft = 'card_left';
    case CardDeleted = 'card_deleted';
    case CardRestored = 'card_restored';

    case CommentAdded = 'comment_added';
    case CommentDeleted = 'comment_deleted';

    public function group(): WallEventGroup
    {
        return match ($this) {
            self::WallCreated, self::WallChanged => WallEventGroup::Wall,
            self::SharingChanged, self::RightsChanged, self::DatesChanged, self::PublicChanged => WallEventGroup::Sharing,
            self::ListCreated, self::ListDuplicated, self::ListArrived, self::ListChanged, self::ListLeft, self::ListDeleted, self::ListRestored => WallEventGroup::Lists,
            self::CommentAdded, self::CommentDeleted => WallEventGroup::Comments,
            default => WallEventGroup::Cards,
        };
    }

    /** The sentence of the line: « %actor% a … ». */
    public function sentenceKey(): string
    {
        return 'wallHistory'.$this->name.'Text';
    }

    /** Its snapshot is a card that « Restaurer » can bring back. */
    public function takesACard(): bool
    {
        return \in_array($this, [self::CardDeleted, self::CardRejected, self::CardLeft], true);
    }

    /** Its snapshot is a list, with every card of it. */
    public function takesAList(): bool
    {
        return \in_array($this, [self::ListDeleted, self::ListLeft], true);
    }
}
