<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

use App\Entity\CollaborativeDocument;
use App\Entity\FileLibraryNode;
use App\Entity\User;
use App\Enum\OfficeFileType;
use App\Service\OnlyOffice\BlankOfficeDocument;
use App\Service\OnlyOffice\OfficeFileSaver;
use App\Service\StagedUpload;
use App\Service\UploadIntake;
use Doctrine\ORM\EntityManagerInterface;

/**
 * « Nouveau document » (design/validated/collaborative-office-documents.md §9): blank, or a **copy**
 * of a model of the teacher's library, or one sent from their computer (which formats, and how each is
 * read: CollaborativeDocumentModelReader). The model's type decides: a spreadsheet model makes a
 * spreadsheet whatever was ticked.
 *
 * Copied, never linked: writing in the document never touches the model, and changing the model
 * afterwards changes nothing here.
 */
final class CollaborativeDocumentCreator
{
    public function __construct(
        private readonly OfficeFileSaver $saver,
        private readonly CollaborativeDocumentModelReader $models,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** @throws CollaborativeDocumentRefused when the model cannot be one, or could not be converted */
    public function create(User $owner, string $title, OfficeFileType $type, StagedUpload|FileLibraryNode|null $model = null): CollaborativeDocument
    {
        if (null !== $model) {
            ['type' => $type, 'bytes' => $bytes] = $this->models->read($model);
        } else {
            $bytes = BlankOfficeDocument::bytes($type);
        }

        $file = $this->saver->create($type, $bytes);
        $document = new CollaborativeDocument($owner, $this->title($title, $model), $file);
        if ($model instanceof FileLibraryNode) {
            $document->setTemplate($model);
        }

        $this->entityManager->persist($document);
        $this->entityManager->flush();

        return $document;
    }

    private function title(string $title, StagedUpload|FileLibraryNode|null $model): string
    {
        $title = trim($title);
        if ('' === $title && null !== $model) {
            $title = pathinfo(UploadIntake::originalName($model), \PATHINFO_FILENAME);
        }

        return mb_substr('' === $title ? 'Document' : $title, 0, 180);
    }
}
