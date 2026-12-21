<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CollaborativeDocumentDistribution;
use App\Repository\CollaborativeDocumentShareRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A document handed out to **one** class (design/validated/collaborative-office-documents.md §5, §6):
 * the second tier, like a launched quiz or a survey campaign. Its copies were made from the document
 * as it stood at that moment; writing in the document afterwards changes none of them.
 *
 * **Its three dates are permissions, read again at every opening** (§3, §6), never a display:
 *
 * - `opensAt` - before it, students do not see their copy (null: at once);
 * - `editableUntil` - at it, every copy is frozen (§11); students read, no longer write (null: no
 *   end). Required when the share is a travail à faire;
 * - `closesAt` - after it, students no longer see it at all; the teacher keeps it (null: as long as
 *   the share exists). Never before `editableUntil`.
 *
 * Deleting is a stamp, like the document's: the copies are pupils' work, kept two years after their
 * freeze (§5).
 */
#[ORM\Entity(repositoryClass: CollaborativeDocumentShareRepository::class)]
#[ORM\Table(name: 'collaborative_document_share')]
#[ORM\Index(name: 'idx_collab_share_editable_until', columns: ['editable_until'])]
class CollaborativeDocumentShare
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // The lot the groups came from, for the record: the members were copied, a lot changed since
    // moves nobody (§5).
    #[ORM\ManyToOne(targetEntity: GroupBatch::class)]
    #[ORM\JoinColumn(name: 'group_batch_id', nullable: true, onDelete: 'SET NULL')]
    private ?GroupBatch $groupBatch = null;

    #[ORM\Column(name: 'group_batch_name', length: 255, nullable: true)]
    private ?string $groupBatchName = null;

    #[ORM\Column(name: 'opens_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $opensAt = null;

    #[ORM\Column(name: 'editable_until', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $editableUntil = null;

    #[ORM\Column(name: 'closes_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $closesAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $instructions = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'deleted_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    /** @var Collection<int, CollaborativeDocumentCopy> */
    #[ORM\OneToMany(mappedBy: 'share', targetEntity: CollaborativeDocumentCopy::class, cascade: ['persist'])]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $copies;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: CollaborativeDocument::class)]
        #[ORM\JoinColumn(name: 'document_id', nullable: false)]
        private CollaborativeDocument $document,
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'author_id', nullable: false)]
        private User $author,
        #[ORM\ManyToOne(targetEntity: Program::class)]
        #[ORM\JoinColumn(name: 'program_id', nullable: false)]
        private Program $program,
        #[ORM\Column(length: 20, enumType: CollaborativeDocumentDistribution::class)]
        private CollaborativeDocumentDistribution $distribution,
    ) {
        $this->createdAt = new \DateTimeImmutable();
        $this->copies = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDocument(): CollaborativeDocument
    {
        return $this->document;
    }

    public function getAuthor(): User
    {
        return $this->author;
    }

    public function isAuthoredBy(User $user): bool
    {
        return $this->author->getId() === $user->getId();
    }

    public function getProgram(): Program
    {
        return $this->program;
    }

    public function getDistribution(): CollaborativeDocumentDistribution
    {
        return $this->distribution;
    }

    public function getGroupBatch(): ?GroupBatch
    {
        return $this->groupBatch;
    }

    public function getGroupBatchName(): ?string
    {
        return $this->groupBatchName;
    }

    public function setGroupBatch(?GroupBatch $groupBatch): void
    {
        $this->groupBatch = $groupBatch;
        $this->groupBatchName = $groupBatch?->getName();
    }

    public function getOpensAt(): ?\DateTimeImmutable
    {
        return $this->opensAt;
    }

    public function getEditableUntil(): ?\DateTimeImmutable
    {
        return $this->editableUntil;
    }

    public function getClosesAt(): ?\DateTimeImmutable
    {
        return $this->closesAt;
    }

    /**
     * The three dates, together: they are only ever valid together (App\Service\CollaborativeDocument\
     * CollaborativeDocumentSchedule::refusal()).
     */
    public function setDates(?\DateTimeImmutable $opensAt, ?\DateTimeImmutable $editableUntil, ?\DateTimeImmutable $closesAt): void
    {
        $this->opensAt = $opensAt;
        $this->editableUntil = $editableUntil;
        $this->closesAt = $closesAt;
    }

    public function getInstructions(): ?string
    {
        return $this->instructions;
    }

    public function setInstructions(?string $instructions): void
    {
        $instructions = null === $instructions ? null : trim($instructions);
        $this->instructions = '' === $instructions ? null : $instructions;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getDeletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function isDeleted(): bool
    {
        return null !== $this->deletedAt;
    }

    public function delete(\DateTimeImmutable $at): void
    {
        $this->deletedAt ??= $at;
    }

    /** @return list<CollaborativeDocumentCopy> */
    public function getCopies(): array
    {
        return array_values($this->copies->toArray());
    }

    public function addCopy(CollaborativeDocumentCopy $copy): void
    {
        if (!$this->copies->contains($copy)) {
            $this->copies->add($copy);
        }
    }

    public function getCopy(int $id): ?CollaborativeDocumentCopy
    {
        foreach ($this->copies as $copy) {
            if ($copy->getId() === $id) {
                return $copy;
            }
        }

        return null;
    }

    /** The copy a student writes in, if they are in one. */
    public function getCopyOf(User $student): ?CollaborativeDocumentCopy
    {
        foreach ($this->copies as $copy) {
            if ($copy->hasMember($student)) {
                return $copy;
            }
        }

        return null;
    }
}
