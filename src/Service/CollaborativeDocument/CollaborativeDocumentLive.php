<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

use App\Entity\CollaborativeDocument;
use App\Entity\CollaborativeDocumentCopy;
use App\Entity\CollaborativeDocumentShare;
use App\Entity\OfficeFile;
use App\Repository\CollaborativeDocumentCopyRepository;
use App\Repository\CollaborativeDocumentRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Tells the open screens that a file moved - somebody came in or left, a save came back, a freeze
 * (design/validated/collaborative-office-documents.md §9). **The hub carries no content**, like the
 * walls': a signal on a private topic, then each page asks for its own reading.
 *
 * **Never throws**: what it reports is already recorded, and CI's hub refuses every publish.
 */
final class CollaborativeDocumentLive
{
    public function __construct(
        private readonly HubInterface $hub,
        private readonly CollaborativeDocumentCopyRepository $copies,
        private readonly CollaborativeDocumentRepository $documents,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function shareTopic(CollaborativeDocumentShare $share): string
    {
        return \sprintf('/collaborative-documents/shares/%d', (int) $share->getId());
    }

    public function copyTopic(CollaborativeDocumentCopy $copy): string
    {
        return \sprintf('/collaborative-documents/copies/%d', (int) $copy->getId());
    }

    public function documentTopic(CollaborativeDocument $document): string
    {
        return \sprintf('/collaborative-documents/%d', (int) $document->getId());
    }

    public function fileChanged(OfficeFile $file): void
    {
        $copy = $this->copies->findOneByOfficeFile($file);
        if (null !== $copy) {
            $this->publish([$this->copyTopic($copy), $this->shareTopic($copy->getShare())]);

            return;
        }

        $document = $this->documents->findOneByOfficeFile($file);
        if (null !== $document) {
            $this->publish([$this->documentTopic($document)]);
        }
    }

    public function shareChanged(CollaborativeDocumentShare $share): void
    {
        $topics = [$this->shareTopic($share)];
        foreach ($share->getCopies() as $copy) {
            $topics[] = $this->copyTopic($copy);
        }

        $this->publish($topics);
    }

    /** @param list<string> $topics */
    private function publish(array $topics): void
    {
        try {
            $this->hub->publish(new Update($topics, json_encode(['at' => time()], \JSON_THROW_ON_ERROR), true));
        } catch (\Throwable $exception) {
            $this->logger->warning('The collaborative document screens could not be told of a change.', [
                'topics' => $topics,
                'exception' => $exception,
            ]);
        }
    }
}
