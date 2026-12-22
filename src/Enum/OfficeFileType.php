<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What an App\Entity\OfficeFile is edited as (design/validated/collaborative-office-documents.md §5):
 * a text document, a spreadsheet or - since 2026-12-22 - a presentation.
 *
 * The value is OnlyOffice's own `documentType`, which is why it is `cell` and not `spreadsheet`.
 */
enum OfficeFileType: string
{
    case Word = 'word';
    case Cell = 'cell';
    case Slide = 'slide';

    public function extension(): string
    {
        return match ($this) {
            self::Word => 'docx',
            self::Cell => 'xlsx',
            self::Slide => 'pptx',
        };
    }

    public function mimeType(): string
    {
        return match ($this) {
            self::Word => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            self::Cell => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            self::Slide => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        };
    }

    public function labelKey(): string
    {
        return match ($this) {
            self::Word => 'officeFileTypeWordLabel',
            self::Cell => 'officeFileTypeCellLabel',
            self::Slide => 'officeFileTypeSlideLabel',
        };
    }

    /** The letter of its pictogram, the one people know from the desktop applications. */
    public function letter(): string
    {
        return match ($this) {
            self::Word => 'W',
            self::Cell => 'X',
            self::Slide => 'P',
        };
    }

    /**
     * The type a **model** gives the document made from it, or null when it cannot be one. A model
     * that is not already in the type's own format is turned into it once, at the creation
     * (App\Service\CollaborativeDocument\CollaborativeDocumentModelReader).
     */
    public static function fromModelFilename(string $filename): ?self
    {
        return match (strtolower(pathinfo($filename, \PATHINFO_EXTENSION))) {
            'docx', 'doc', 'odt' => self::Word,
            'xlsx', 'xls', 'ods', 'csv' => self::Cell,
            'pptx', 'ppt', 'odp' => self::Slide,
            default => null,
        };
    }
}
