<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Why an App\Entity\OfficeFileRevision exists (design/validated/collaborative-office-documents.md
 * §4.4, §4.5, §11).
 *
 * - `initial`: the file a document or a copy was born with - a blank one, the model, the document;
 * - `close`: everybody left and OnlyOffice handed the file back (status 2);
 * - `checkpoint`: a forced save during a session (status 6). **One per file**, rewritten in place;
 * - `freeze`: the file as it stood when the share stopped being editable - the hand-in of a travail;
 * - `restore`: an older revision made current again by its share's author;
 * - `stale`: a save that came back under a key that is no longer the file's. Kept, never current.
 */
enum OfficeFileRevisionReason: string implements HasBadge
{
    case Initial = 'initial';
    case Close = 'close';
    case Checkpoint = 'checkpoint';
    case Freeze = 'freeze';
    case Restore = 'restore';
    case Stale = 'stale';

    public function labelKey(): string
    {
        return match ($this) {
            self::Initial => 'officeRevisionInitialLabel',
            self::Close => 'officeRevisionCloseLabel',
            self::Checkpoint => 'officeRevisionCheckpointLabel',
            self::Freeze => 'officeRevisionFreezeLabel',
            self::Restore => 'officeRevisionRestoreLabel',
            self::Stale => 'officeRevisionStaleLabel',
        };
    }

    public function badgeTone(): BadgeTone
    {
        return match ($this) {
            self::Initial => BadgeTone::Gray,
            self::Close => BadgeTone::Blue,
            self::Checkpoint => BadgeTone::Teal,
            self::Freeze => BadgeTone::Purple,
            self::Restore => BadgeTone::Gold,
            self::Stale => BadgeTone::Red,
        };
    }
}
