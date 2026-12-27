<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One question of an answer-card session, with everything the cards said about it: a quiz's question
 * is copied at launch, so that changing the quiz afterwards rewrites no result.
 *
 * A vote is a map from the unit's rank in AnswerCardSession::getUnits() to the option's rank; a unit
 * whose card was not read is absent from it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'answer_card_question')]
#[ORM\UniqueConstraint(name: 'uniq_answer_card_question_position', columns: ['session_id', 'position'])]
class AnswerCardQuestion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // The rank of the right option, or null: a flash question whose answer nobody gave yet.
    #[ORM\Column(name: 'correct_option', type: Types::SMALLINT, nullable: true)]
    private ?int $correctOption = null;

    /** @var array<int, int> */
    #[ORM\Column(name: 'first_votes', type: Types::JSON)]
    private array $firstVotes = [];

    /** @var array<int, int>|null null as long as nobody was asked to vote again */
    #[ORM\Column(name: 'second_votes', type: Types::JSON, nullable: true)]
    private ?array $secondVotes = null;

    /** @param list<string> $options from two to four; an empty text shows its letter alone */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: AnswerCardSession::class, inversedBy: 'questions')]
        #[ORM\JoinColumn(name: 'session_id', nullable: false, onDelete: 'CASCADE')]
        private AnswerCardSession $session,
        #[ORM\Column(type: Types::SMALLINT)]
        private int $position,
        // Empty: the question was asked aloud.
        #[ORM\Column(type: Types::TEXT)]
        private string $statement,
        #[ORM\Column(type: Types::JSON)]
        private array $options,
        #[ORM\Column(name: 'image_storage_key', length: 255, nullable: true)]
        private ?string $imageStorageKey = null,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSession(): AnswerCardSession
    {
        return $this->session;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getStatement(): string
    {
        return $this->statement;
    }

    /** @return list<string> */
    public function getOptions(): array
    {
        return $this->options;
    }

    /** @param list<string> $options */
    public function setOptions(array $options): static
    {
        $this->options = $options;

        return $this;
    }

    public function getImageStorageKey(): ?string
    {
        return $this->imageStorageKey;
    }

    public function getCorrectOption(): ?int
    {
        return $this->correctOption;
    }

    public function setCorrectOption(?int $correctOption): static
    {
        $this->correctOption = $correctOption;

        return $this;
    }

    /** @return array<int, int> */
    public function getFirstVotes(): array
    {
        return $this->firstVotes;
    }

    /** @return array<int, int>|null */
    public function getSecondVotes(): ?array
    {
        return $this->secondVotes;
    }

    /**
     * The votes of one round, null for a second one that never took place.
     *
     * @return array<int, int>|null
     */
    public function votesOf(int $round): ?array
    {
        return 0 === $round ? $this->firstVotes : $this->secondVotes;
    }

    /** @param array<int, int> $votes */
    public function setVotes(int $round, array $votes): static
    {
        if (0 === $round) {
            $this->firstVotes = $votes;
        } else {
            $this->secondVotes = $votes;
        }

        return $this;
    }

    /** A second vote somebody opened and no card answered never took place. */
    public function forgetEmptySecondVote(): static
    {
        if ([] === $this->secondVotes) {
            $this->secondVotes = null;
        }

        return $this;
    }
}
