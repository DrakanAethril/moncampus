<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AnswerCardCountedVote;
use App\Enum\AnswerCardMissedCard;
use App\Enum\AnswerCardMode;
use App\Enum\AnswerCardPhase;
use App\Repository\AnswerCardSessionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One time a class answered with its paper cards (design/validated/answer-cards.md): who held which
 * card, the questions, the votes, and what the projected screen shows at this moment.
 *
 * - **Its owner's alone** (App\Security\Voter\AnswerCardSessionVoter), administrators included.
 * - **`$units` is frozen at launch**: a unit is whoever raises one card, a student or a group of a lot.
 *   Everything else names a unit by its rank in that list - the votes, the absent, the one called.
 * - While it runs, App\Service\AnswerCard\AnswerCardRunner alone writes it, under a lock: the phone
 *   and the projected page act on it at once.
 * - Deleted once its class's school year is over (app:purge-platform-activity). The marks made out of
 *   it are Grade rows of `$evaluation`, and stay.
 *
 * @phpstan-type AnswerCardUnitRow array{card: int, group: ?int, students: list<int>}
 */
#[ORM\Entity(repositoryClass: AnswerCardSessionRepository::class)]
#[ORM\Table(name: 'answer_card_session')]
#[ORM\Index(name: 'idx_answer_card_session_owner_started', columns: ['owner_id', 'started_at'])]
class AnswerCardSession
{
    public const float DEFAULT_SCALE = 20.0;
    public const float DEFAULT_COEFFICIENT = 1.0;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // The lot's name when a card stood for a group, null when each student held their own.
    #[ORM\Column(name: 'batch_name', length: 255, nullable: true)]
    private ?string $batchName = null;

    /** @var list<int> ranks of the units said absent */
    #[ORM\Column(name: 'absent_units', type: Types::JSON)]
    private array $absentUnits = [];

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position = 0;

    // 0 for the first vote, 1 for the second.
    #[ORM\Column(type: Types::SMALLINT)]
    private int $round = 0;

    #[ORM\Column(length: 10, enumType: AnswerCardPhase::class)]
    private AnswerCardPhase $phase = AnswerCardPhase::Ask;

    #[ORM\Column(name: 'show_spread')]
    private bool $showSpread = false;

    #[ORM\Column(name: 'show_answer')]
    private bool $showAnswer = false;

    #[ORM\Column(name: 'show_names')]
    private bool $showNames = true;

    #[ORM\Column(name: 'called_unit', type: Types::SMALLINT, nullable: true)]
    private ?int $calledUnit = null;

    // Within a group, the member asked to speak for it.
    #[ORM\Column(name: 'called_student_id', nullable: true)]
    private ?int $calledStudentId = null;

    // What the two screens compare: moved by every action.
    #[ORM\Column]
    private int $revision = 0;

    #[ORM\Column(name: 'started_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column(name: 'ended_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $endedAt = null;

    #[ORM\Column]
    private bool $graded = false;

    #[ORM\ManyToOne(targetEntity: Topic::class)]
    #[ORM\JoinColumn(name: 'topic_id', nullable: true, onDelete: 'SET NULL')]
    private ?Topic $topic = null;

    #[ORM\Column]
    private float $scale = self::DEFAULT_SCALE;

    #[ORM\Column]
    private float $coefficient = self::DEFAULT_COEFFICIENT;

    #[ORM\Column(name: 'counted_vote', length: 10, enumType: AnswerCardCountedVote::class)]
    private AnswerCardCountedVote $countedVote = AnswerCardCountedVote::First;

    #[ORM\Column(name: 'missed_card', length: 10, enumType: AnswerCardMissedCard::class)]
    private AnswerCardMissedCard $missedCard = AnswerCardMissedCard::Wrong;

    // The evaluation its marks were written in; null until « Convertir en notes ».
    #[ORM\ManyToOne(targetEntity: Evaluation::class)]
    #[ORM\JoinColumn(name: 'evaluation_id', nullable: true, onDelete: 'SET NULL')]
    private ?Evaluation $evaluation = null;

    /** @var Collection<int, AnswerCardQuestion> */
    #[ORM\OneToMany(mappedBy: 'session', targetEntity: AnswerCardQuestion::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $questions;

    /** @param list<AnswerCardUnitRow> $units */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'owner_id', nullable: false, onDelete: 'CASCADE')]
        private User $owner,
        #[ORM\ManyToOne(targetEntity: Program::class)]
        #[ORM\JoinColumn(name: 'program_id', nullable: false, onDelete: 'CASCADE')]
        private Program $program,
        #[ORM\Column(length: 10, enumType: AnswerCardMode::class)]
        private AnswerCardMode $mode,
        // The quiz's name, or empty for flash questions.
        #[ORM\Column(length: 255)]
        private string $title,
        #[ORM\Column(type: Types::JSON)]
        private array $units,
    ) {
        $this->startedAt = new \DateTimeImmutable();
        $this->questions = new ArrayCollection();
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
        return $this->owner === $user || (null !== $user->getId() && $this->owner->getId() === $user->getId());
    }

    public function getProgram(): Program
    {
        return $this->program;
    }

    public function getMode(): AnswerCardMode
    {
        return $this->mode;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    /** @return list<AnswerCardUnitRow> */
    public function getUnits(): array
    {
        return $this->units;
    }

    public function getBatchName(): ?string
    {
        return $this->batchName;
    }

    public function setBatchName(?string $batchName): static
    {
        $this->batchName = $batchName;

        return $this;
    }

    public function isByGroup(): bool
    {
        return null !== $this->batchName;
    }

    /** @return list<int> */
    public function getAbsentUnits(): array
    {
        return $this->absentUnits;
    }

    public function isAbsent(int $unit): bool
    {
        return \in_array($unit, $this->absentUnits, true);
    }

    public function setAbsent(int $unit, bool $absent): static
    {
        $others = array_values(array_filter($this->absentUnits, static fn (int $other): bool => $other !== $unit));
        $this->absentUnits = $absent ? [...$others, $unit] : $others;

        return $this;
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

    public function getRound(): int
    {
        return $this->round;
    }

    public function setRound(int $round): static
    {
        $this->round = $round;

        return $this;
    }

    public function getPhase(): AnswerCardPhase
    {
        return $this->phase;
    }

    public function setPhase(AnswerCardPhase $phase): static
    {
        $this->phase = $phase;

        return $this;
    }

    public function isShowingSpread(): bool
    {
        return $this->showSpread;
    }

    public function setShowSpread(bool $showSpread): static
    {
        $this->showSpread = $showSpread;

        return $this;
    }

    public function isShowingAnswer(): bool
    {
        return $this->showAnswer;
    }

    public function setShowAnswer(bool $showAnswer): static
    {
        $this->showAnswer = $showAnswer;

        return $this;
    }

    public function isShowingNames(): bool
    {
        return $this->showNames;
    }

    public function setShowNames(bool $showNames): static
    {
        $this->showNames = $showNames;

        return $this;
    }

    public function getCalledUnit(): ?int
    {
        return $this->calledUnit;
    }

    public function getCalledStudentId(): ?int
    {
        return $this->calledStudentId;
    }

    public function call(?int $unit, ?int $studentId): static
    {
        $this->calledUnit = $unit;
        $this->calledStudentId = $studentId;

        return $this;
    }

    public function getRevision(): int
    {
        return $this->revision;
    }

    public function moveRevision(): static
    {
        ++$this->revision;

        return $this;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getEndedAt(): ?\DateTimeImmutable
    {
        return $this->endedAt;
    }

    public function setEndedAt(?\DateTimeImmutable $endedAt): static
    {
        $this->endedAt = $endedAt;

        return $this;
    }

    public function isRunning(): bool
    {
        return null === $this->endedAt;
    }

    public function isGraded(): bool
    {
        return $this->graded;
    }

    public function setGrading(bool $graded, ?Topic $topic, float $scale, float $coefficient, AnswerCardCountedVote $countedVote, AnswerCardMissedCard $missedCard): static
    {
        $this->graded = $graded;
        $this->topic = $topic;
        $this->scale = $scale;
        $this->coefficient = $coefficient;
        $this->countedVote = $countedVote;
        $this->missedCard = $missedCard;

        return $this;
    }

    public function getTopic(): ?Topic
    {
        return $this->topic;
    }

    public function getScale(): float
    {
        return $this->scale;
    }

    public function getCoefficient(): float
    {
        return $this->coefficient;
    }

    public function getCountedVote(): AnswerCardCountedVote
    {
        return $this->countedVote;
    }

    public function getMissedCard(): AnswerCardMissedCard
    {
        return $this->missedCard;
    }

    public function getEvaluation(): ?Evaluation
    {
        return $this->evaluation;
    }

    public function setEvaluation(?Evaluation $evaluation): static
    {
        $this->evaluation = $evaluation;

        return $this;
    }

    /** @return list<AnswerCardQuestion> in the order they are asked */
    public function getQuestions(): array
    {
        $questions = array_values($this->questions->toArray());
        usort($questions, static fn (AnswerCardQuestion $a, AnswerCardQuestion $b): int => $a->getPosition() <=> $b->getPosition());

        return $questions;
    }

    public function addQuestion(AnswerCardQuestion $question): static
    {
        $this->questions->add($question);

        return $this;
    }

    public function removeQuestion(AnswerCardQuestion $question): static
    {
        $this->questions->removeElement($question);

        return $this;
    }

    public function currentQuestion(): AnswerCardQuestion
    {
        foreach ($this->questions as $question) {
            if ($question->getPosition() === $this->position) {
                return $question;
            }
        }

        throw new \LogicException(\sprintf('Answer-card session %d has no question at position %d.', (int) $this->id, $this->position));
    }
}
