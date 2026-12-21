<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Who writes in which copy (design/validated/collaborative-office-documents.md §5). **Copied at the
 * share** from the lot's groups, the class, the student or the students chosen: a lot changed
 * afterwards moves nobody. The share's author adds, removes or moves a student by hand.
 */
#[ORM\Entity]
#[ORM\Table(name: 'collaborative_document_copy_member')]
#[ORM\UniqueConstraint(name: 'uniq_collab_copy_member', columns: ['copy_id', 'student_id'])]
class CollaborativeDocumentCopyMember
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: CollaborativeDocumentCopy::class, inversedBy: 'members')]
        #[ORM\JoinColumn(name: 'copy_id', nullable: false, onDelete: 'CASCADE')]
        private CollaborativeDocumentCopy $copy,
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'student_id', nullable: false, onDelete: 'CASCADE')]
        private User $student,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCopy(): CollaborativeDocumentCopy
    {
        return $this->copy;
    }

    public function getStudent(): User
    {
        return $this->student;
    }
}
