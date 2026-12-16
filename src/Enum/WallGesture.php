<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * The columns of a wall's rights grid (design/validated/collaborative-walls-v2.md §4.2): what a
 * row - teachers, students, visitors - may be allowed to do on a wall that is not theirs.
 *
 * - `WallEdit`: the wall's settings (title, ground, display, moderation) and the validation of the
 *   cards awaiting it. Never sharing, the grid, the locks, the dates, the history or the deletion:
 *   those stay with the creator whatever the grid says.
 * - `ListCreate` / `ListEdit` / `ListDelete`: add (or duplicate, or copy here) a list; rename,
 *   recolour it; delete it with its cards, or move it to another wall.
 * - `CardCreate` / `CardEdit` / `CardDelete`: add (or duplicate, or copy here) a card; change what
 *   it holds, tick it, move it within the wall; delete it, or move it to another wall.
 * - `Comment`: write a comment on a card one reads, and withdraw one's own.
 *
 * The order of the cases is the order of the grid's columns and of the stored lists.
 */
enum WallGesture: string
{
    case WallEdit = 'wall_edit';
    case ListCreate = 'list_create';
    case ListEdit = 'list_edit';
    case ListDelete = 'list_delete';
    case CardCreate = 'card_create';
    case CardEdit = 'card_edit';
    case CardDelete = 'card_delete';
    case Comment = 'comment';

    public function labelKey(): string
    {
        return match ($this) {
            self::WallEdit => 'wallGestureWallEditLabel',
            self::ListCreate, self::CardCreate => 'wallGestureCreateLabel',
            self::ListEdit, self::CardEdit => 'wallGestureEditLabel',
            self::ListDelete, self::CardDelete => 'wallGestureDeleteLabel',
            self::Comment => 'wallGestureCommentLabel',
        };
    }

    /** The heading the column sits under in the grid: « Mur », « Listes », « Cartes », « Commentaires ». */
    public function groupKey(): string
    {
        return match ($this) {
            self::WallEdit => 'wallRightsWallGroupLabel',
            self::ListCreate, self::ListEdit, self::ListDelete => 'wallRightsListsGroupLabel',
            self::CardCreate, self::CardEdit, self::CardDelete => 'wallRightsCardsGroupLabel',
            self::Comment => 'wallRightsCommentsGroupLabel',
        };
    }

    /** The gestures a locked list refuses to everybody but the creator - commenting is not one. */
    public function isStoppedByALock(): bool
    {
        return \in_array($this, [self::ListEdit, self::ListDelete, self::CardCreate, self::CardEdit, self::CardDelete], true);
    }
}
