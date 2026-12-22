<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

use App\Entity\FileLibraryNode;
use App\Enum\OfficeFileType;
use App\Service\CsvTable;
use App\Service\OnlyOffice\CsvWorkbook;
use App\Service\OnlyOffice\OnlyOfficeConverter;
use App\Service\OnlyOffice\OnlyOfficeUnavailable;
use App\Service\StagedUpload;
use App\Service\UploadIntake;
use Psr\Log\LoggerInterface;

/**
 * The model of a « Nouveau document », as bytes in the one format its type is edited in
 * (design/validated/collaborative-office-documents.md §9):
 *
 * - .docx, .xlsx, .pptx: as they are;
 * - .doc, .xls, .ppt, .odt, .ods, .odp: converted by OnlyOffice, once. The document lives in the Office format from
 *   then on - what everything after it (copies, revisions, PDF export) is written for;
 * - .csv: made a workbook here (App\Service\OnlyOffice\CsvWorkbook), OnlyOffice not being asked.
 */
final class CollaborativeDocumentModelReader
{
    /** Past this a CSV is a database, not a model - and its cells would not fit in a worker's memory. */
    private const int CSV_MAX_BYTES = 2 * 1024 * 1024;

    public function __construct(
        private readonly UploadIntake $uploads,
        private readonly OnlyOfficeConverter $converter,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array{type: OfficeFileType, bytes: string}
     *
     * @throws CollaborativeDocumentRefused
     */
    public function read(StagedUpload|FileLibraryNode $model): array
    {
        // The name the file was **uploaded** under: a library file is renamed to anything, with no
        // extension included (App\Validator\AllowedUploadValidator reads it the same way).
        $filename = $model instanceof FileLibraryNode ? $model->getOriginalName() ?? $model->getName() : $model->originalName;
        $type = OfficeFileType::fromModelFilename($filename);
        $key = $model instanceof FileLibraryNode ? (string) $model->getStorageKey() : $model->key;
        if (null === $type || '' === $key) {
            throw new CollaborativeDocumentRefused('collabDocumentModelRefusedMessage');
        }

        $extension = strtolower(pathinfo($filename, \PATHINFO_EXTENSION));
        if ('csv' === $extension) {
            if (UploadIntake::size($model) > self::CSV_MAX_BYTES) {
                throw new CollaborativeDocumentRefused('collabDocumentModelCsvTooLargeMessage');
            }

            return ['type' => $type, 'bytes' => CsvWorkbook::bytes(CsvTable::fromContent($this->contentOf($model)))];
        }

        if ($type->extension() === $extension) {
            return ['type' => $type, 'bytes' => $this->contentOf($model)];
        }

        try {
            return ['type' => $type, 'bytes' => $this->converter->modelTo($type, $key, $extension)];
        } catch (OnlyOfficeUnavailable $exception) {
            $this->logger->warning('A model could not be converted for a collaborative document.', ['extension' => $extension, 'exception' => $exception]);

            throw new CollaborativeDocumentRefused('collabDocumentModelNotConvertedMessage');
        }
    }

    private function contentOf(StagedUpload|FileLibraryNode $model): string
    {
        $path = $this->uploads->asLocalFile($model)->getPathname();

        try {
            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }
}
