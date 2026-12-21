<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CollaborativeDocumentRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A teacher's editable document, Word or Excel (design/validated/collaborative-office-documents.md
 * §5): the first of the three tiers, like a quiz of the library. It belongs to no class - its
 * shares do.
 *
 * - The model it came from is kept for the record only: it was **copied** at creation, and changing
 *   or deleting it changes nothing here.
 * - Its co-authors are colleagues who write in it and share it to their own classes; renaming, the
 *   co-authors and the deletion stay the owner's (App\Security\Voter\CollaborativeDocumentVoter).
 * - **Deleting is a stamp**: the shares made from it are pupils' work, kept for two years after their
 *   freeze (§5, « Conservation »), and they need this row to stay readable to the purge.
 */
#[ORM\Entity(repositoryClass: CollaborativeDocumentRepository::class)]
#[ORM\Table(name: 'collaborative_document')]
class CollaborativeDocument
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private string $title;

    #[ORM\ManyToOne(targetEntity: FileLibraryNode::class)]
    #[ORM\JoinColumn(name: 'template_node_id', nullable: true, onDelete: 'SET NULL')]
    private ?FileLibraryNode $templateNode = null;

    // The model's name when it was copied: the node may be renamed or deleted since.
    #[ORM\Column(name: 'template_name', length: 255, nullable: true)]
    private ?string $templateName = null;

    /** @var Collection<int, User> */
    #[ORM\ManyToMany(targetEntity: User::class)]
    #[ORM\JoinTable(name: 'collaborative_document_co_author')]
    #[ORM\JoinColumn(name: 'document_id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'user_id', onDelete: 'CASCADE')]
    private Collection $coAuthors;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(name: 'deleted_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
        private User $owner,
        string $title,
        #[ORM\OneToOne(targetEntity: OfficeFile::class)]
        #[ORM\JoinColumn(name: 'office_file_id', nullable: false)]
        private OfficeFile $officeFile,
    ) {
        $this->title = $title;
        $this->coAuthors = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->owner->getId() === $user->getId();
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function rename(string $title): void
    {
        $this->title = $title;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getOfficeFile(): OfficeFile
    {
        return $this->officeFile;
    }

    public function getTemplateNode(): ?FileLibraryNode
    {
        return $this->templateNode;
    }

    public function getTemplateName(): ?string
    {
        return $this->templateName;
    }

    public function setTemplate(FileLibraryNode $node): void
    {
        $this->templateNode = $node;
        $this->templateName = $node->getName();
    }

    /** @return list<User> */
    public function getCoAuthors(): array
    {
        return array_values($this->coAuthors->toArray());
    }

    public function isCoAuthor(User $user): bool
    {
        foreach ($this->coAuthors as $coAuthor) {
            if ($coAuthor->getId() === $user->getId()) {
                return true;
            }
        }

        return false;
    }

    /** @param iterable<User> $users the whole list: whoever is not in it is no longer a co-author */
    public function setCoAuthors(iterable $users): void
    {
        $this->coAuthors->clear();
        foreach ($users as $user) {
            if ($user->getId() !== $this->owner->getId() && !$this->coAuthors->contains($user)) {
                $this->coAuthors->add($user);
            }
        }
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function touch(\DateTimeImmutable $at): void
    {
        $this->updatedAt = $at;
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
}
