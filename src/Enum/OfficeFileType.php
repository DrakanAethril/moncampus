<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What an App\Entity\OfficeFile is edited as (design/validated/collaborative-office-documents.md §5):
 * a text document or a spreadsheet. No presentation, by the user's decision of 2026-12-16.
 *
 * The value is OnlyOffice's own `documentType`, which is why it is `cell` and not `spreadsheet`.
 */
enum OfficeFileType: string
{
    case Word = 'word';
    case Cell = 'cell';

    public function extension(): string
    {
        return match ($this) {
            self::Word => 'docx',
            self::Cell => 'xlsx',
        };
    }

    public function mimeType(): string
    {
        return match ($this) {
            self::Word => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            self::Cell => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        };
    }

    public function labelKey(): string
    {
        return match ($this) {
            self::Word => 'officeFileTypeWordLabel',
            self::Cell => 'officeFileTypeCellLabel',
        };
    }

    /** The type a file of the library is edited as, or null when it is neither a .docx nor a .xlsx. */
    public static function fromFilename(string $filename): ?self
    {
        return match (strtolower(pathinfo($filename, \PATHINFO_EXTENSION))) {
            'docx' => self::Word,
            'xlsx' => self::Cell,
            default => null,
        };
    }
}
