<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\OfficeFileRevisionReason;
use App\Repository\OfficeFileRevisionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One version of an App\Entity\OfficeFile kept for good (design/validated/collaborative-office-
 * documents.md §5): the file born, each closing save, each freeze, each restoration - and the single
 * checkpoint of the session in progress, rewritten in place (§4.5).
 *
 * `$authors` is who changed what, as OnlyOffice told it in `history.changes[].user` of the callback:
 * `{userId: number of changes}`. Summed over the revisions it is the contribution bar of the share's
 * follow-up (App\Service\CollaborativeDocument\CollaborativeDocumentContributions).
 */
#[ORM\Entity(repositoryClass: OfficeFileRevisionRepository::class)]
#[ORM\Table(name: 'office_file_revision')]
#[ORM\UniqueConstraint(name: 'uniq_office_file_revision_number', columns: ['office_file_id', 'number'])]
class OfficeFileRevision
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * User id => number of changes. Ids are never 0, so the array is never a list and is stored
     * as a JSON object.
     *
     * @var array<int, int>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $authors = [];

    /** @param array<array-key, int> $authors */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: OfficeFile::class)]
        #[ORM\JoinColumn(name: 'office_file_id', nullable: false, onDelete: 'CASCADE')]
        private OfficeFile $officeFile,
        #[ORM\Column]
        private int $number,
        #[ORM\Column(length: 12, enumType: OfficeFileRevisionReason::class)]
        private OfficeFileRevisionReason $reason,
        #[ORM\Column(name: 'storage_key', length: 255)]
        private string $storageKey,
        #[ORM\Column]
        private int $size,
        #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $createdAt,
        array $authors = [],
        // The editing key the save came back under (§4.4: a stale one is kept, never current).
        #[ORM\Column(name: 'editing_key', length: 64, nullable: true)]
        private ?string $editingKey = null,
    ) {
        $this->setAuthors($authors);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOfficeFile(): OfficeFile
    {
        return $this->officeFile;
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    public function getReason(): OfficeFileRevisionReason
    {
        return $this->reason;
    }

    public function getStorageKey(): string
    {
        return $this->storageKey;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getEditingKey(): ?string
    {
        return $this->editingKey;
    }

    /** @return array<int, int> */
    public function getAuthors(): array
    {
        $authors = [];
        foreach ($this->authors as $userId => $count) {
            $authors[(int) $userId] = $count;
        }

        return $authors;
    }

    /** @param array<array-key, int> $authors */
    public function setAuthors(array $authors): void
    {
        $normalized = [];
        foreach ($authors as $userId => $count) {
            if ((int) $userId > 0 && $count > 0) {
                $normalized[(int) $userId] = $count;
            }
        }

        $this->authors = $normalized;
    }

    /** The checkpoint of a session is one row, rewritten (§4.5). */
    /** @param array<array-key, int> $authors */
    public function rewrite(string $storageKey, int $size, \DateTimeImmutable $at, array $authors, ?string $editingKey): void
    {
        $this->storageKey = $storageKey;
        $this->size = $size;
        $this->createdAt = $at;
        $this->editingKey = $editingKey;
        $this->setAuthors($authors);
    }

    /** A checkpoint becomes the freeze revision when OnlyOffice never sent its closing save (§11.4). */
    public function promoteTo(OfficeFileRevisionReason $reason): void
    {
        $this->reason = $reason;
    }
}
