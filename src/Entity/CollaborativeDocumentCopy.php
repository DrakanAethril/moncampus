<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CollaborativeDocumentCopyRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * The copy of a group, a class or a student (design/validated/collaborative-office-documents.md §5):
 * the third tier, what its members edit together and in real time. Made at the share, from the
 * document's current file.
 */
#[ORM\Entity(repositoryClass: CollaborativeDocumentCopyRepository::class)]
#[ORM\Table(name: 'collaborative_document_copy')]
class CollaborativeDocumentCopy
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @var Collection<int, CollaborativeDocumentCopyMember> */
    #[ORM\OneToMany(mappedBy: 'copy', targetEntity: CollaborativeDocumentCopyMember::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $members;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: CollaborativeDocumentShare::class, inversedBy: 'copies')]
        #[ORM\JoinColumn(name: 'share_id', nullable: false, onDelete: 'CASCADE')]
        private CollaborativeDocumentShare $share,
        // « Groupe 3 », « Toute la classe », the student's name.
        #[ORM\Column(length: 180)]
        private string $label,
        #[ORM\Column]
        private int $position,
        #[ORM\OneToOne(targetEntity: OfficeFile::class)]
        #[ORM\JoinColumn(name: 'office_file_id', nullable: false)]
        private OfficeFile $officeFile,
    ) {
        $this->members = new ArrayCollection();
        $share->addCopy($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getShare(): CollaborativeDocumentShare
    {
        return $this->share;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getOfficeFile(): OfficeFile
    {
        return $this->officeFile;
    }

    /** @return list<CollaborativeDocumentCopyMember> */
    public function getMembers(): array
    {
        return array_values($this->members->toArray());
    }

    /** @return list<User> */
    public function getStudents(): array
    {
        $students = array_map(static fn (CollaborativeDocumentCopyMember $member): User => $member->getStudent(), $this->getMembers());
        usort($students, static fn (User $a, User $b): int => strcoll(mb_strtolower($a->getLastFirstName() ?? $a->getUsername()), mb_strtolower($b->getLastFirstName() ?? $b->getUsername())));

        return $students;
    }

    public function hasMember(User $student): bool
    {
        return null !== $this->memberOf($student);
    }

    public function memberOf(User $student): ?CollaborativeDocumentCopyMember
    {
        foreach ($this->members as $member) {
            if ($member->getStudent()->getId() === $student->getId()) {
                return $member;
            }
        }

        return null;
    }

    public function addMember(User $student): void
    {
        if (!$this->hasMember($student)) {
            $this->members->add(new CollaborativeDocumentCopyMember($this, $student));
        }
    }

    public function removeMember(User $student): void
    {
        $member = $this->memberOf($student);
        if (null !== $member) {
            $this->members->removeElement($member);
        }
    }
}
