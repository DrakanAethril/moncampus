<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

use App\Entity\OfficeFile;
use App\Repository\CollaborativeDocumentRepository;
use App\Repository\CollaborativeDocumentShareRepository;
use App\Repository\OfficeFileRevisionRepository;
use App\Service\OnlyOffice\OfficeFileStorage;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The end of what a deletion only took off the screens (design/validated/collaborative-office-
 * documents.md §5, « Conservation »): a deleted share's copies, two years after their freeze (or
 * after the deletion, for a share never frozen), and a deleted document once no share of it is left.
 * Run by app:purge-platform-activity; every object goes to the deferred purge.
 */
final class CollaborativeDocumentPurger
{
    public const int RETENTION_MONTHS = 24;

    public function __construct(
        private readonly CollaborativeDocumentShareRepository $shares,
        private readonly CollaborativeDocumentRepository $documents,
        private readonly OfficeFileRevisionRepository $revisions,
        private readonly OfficeFileStorage $storage,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** @return array{shares: int, documents: int} */
    public function purge(\DateTimeImmutable $now, bool $dryRun = false): array
    {
        $before = $now->modify(\sprintf('-%d months', self::RETENTION_MONTHS));
        $shares = $this->shares->findPurgeable($before);
        $documents = $this->documents->findDeletedWithoutShares();

        if ($dryRun) {
            // A document whose last shares go in this pass is counted with them.
            $leaving = [];
            foreach ($shares as $share) {
                if ($share->getDocument()->isDeleted()) {
                    $leaving[(int) $share->getDocument()->getId()] = true;
                }
            }
            foreach ($documents as $document) {
                $leaving[(int) $document->getId()] = true;
            }

            return ['shares' => \count($shares), 'documents' => \count($leaving)];
        }

        foreach ($shares as $share) {
            foreach ($share->getCopies() as $copy) {
                $file = $copy->getOfficeFile();
                $this->entityManager->remove($copy);
                $this->forget($file);
            }
            $this->entityManager->remove($share);
        }
        $this->entityManager->flush();

        $documents = $this->documents->findDeletedWithoutShares();
        foreach ($documents as $document) {
            $file = $document->getOfficeFile();
            $this->entityManager->remove($document);
            $this->forget($file);
        }
        $this->entityManager->flush();

        return ['shares' => \count($shares), 'documents' => \count($documents)];
    }

    private function forget(OfficeFile $file): void
    {
        $keys = $this->revisions->storageKeysOf($file);
        $keys[] = $file->getStorageKey();
        foreach (array_unique($keys) as $key) {
            $this->storage->forget($key);
        }
        $this->entityManager->remove($file);
    }
}
