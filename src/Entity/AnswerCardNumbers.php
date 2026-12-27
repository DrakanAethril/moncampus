<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AnswerCardNumbersRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Who holds which paper card, for one teacher and one class - or for one lot of that class, whose
 * numbers are its own (design/validated/answer-cards.md). The keys are student ids, or for a lot the
 * group's rank from 0.
 *
 * Written from the first launch, the first print or the first change: until then the alphabetical
 * order decides, and afterwards a newcomer must not shift everybody's card. Read and completed by
 * App\Service\AnswerCard\AnswerCardAssignments alone.
 */
#[ORM\Entity(repositoryClass: AnswerCardNumbersRepository::class)]
#[ORM\Table(name: 'answer_card_numbers')]
class AnswerCardNumbers
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @var array<int, int> */
    #[ORM\Column(type: Types::JSON)]
    private array $numbers = [];

    public function __construct(
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'owner_id', nullable: false, onDelete: 'CASCADE')]
        private User $owner,
        #[ORM\ManyToOne(targetEntity: Program::class)]
        #[ORM\JoinColumn(name: 'program_id', nullable: false, onDelete: 'CASCADE')]
        private Program $program,
        #[ORM\ManyToOne(targetEntity: GroupBatch::class)]
        #[ORM\JoinColumn(name: 'group_batch_id', nullable: true, onDelete: 'CASCADE')]
        private ?GroupBatch $batch = null,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getProgram(): Program
    {
        return $this->program;
    }

    public function getBatch(): ?GroupBatch
    {
        return $this->batch;
    }

    /** @return array<int, int> */
    public function getNumbers(): array
    {
        return $this->numbers;
    }

    /** @param array<int, int> $numbers */
    public function setNumbers(array $numbers): static
    {
        $this->numbers = $numbers;

        return $this;
    }
}
