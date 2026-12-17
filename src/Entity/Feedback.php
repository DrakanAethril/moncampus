<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\FeedbackAudience;
use App\Enum\FeedbackStatus;
use App\Enum\FeedbackTheme;
use App\Repository\FeedbackRepository;
use App\Service\Feedback\FeedbackSchedule;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One « Feedback » (design/validated/feedback.md): a handful of questions asked at the end of a
 * training, an intervention or a lesson, answered in a minute at /feedback/{code}, always without a
 * name.
 *
 * - **Nothing here counts anything.** The answers are FeedbackResponse rows, and neither they nor
 *   this row say who answered or at what time.
 * - **No status column**: Programmé / Ouvert / Clos is read off the two dates by FeedbackSchedule.
 * - Written through App\Service\Feedback\FeedbackWriter alone: the structure freezes with the first
 *   answer, its wording does not.
 * - `$program` is where the teacher files it; only FeedbackAudience::Program makes it a condition of
 *   answering.
 */
#[ORM\Entity(repositoryClass: FeedbackRepository::class)]
#[ORM\Table(name: 'feedback')]
#[ORM\UniqueConstraint(name: 'uniq_feedback_public_code', columns: ['public_code'])]
class Feedback
{
    use AuditableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // The name in Formatool. What the public reads is displayTitle().
    #[ORM\Column(length: 180)]
    private string $name = '';

    // null: the public reads the name.
    #[ORM\Column(name: 'public_title', length: 180, nullable: true)]
    private ?string $publicTitle = null;

    #[ORM\Column(name: 'welcome_enabled')]
    private bool $welcomeEnabled = true;

    #[ORM\Column(name: 'welcome_text', length: 500, nullable: true)]
    private ?string $welcomeText = null;

    // The whole last screen, the author's own words: nothing is added to them.
    #[ORM\Column(length: 500)]
    private string $thanks = '';

    #[ORM\ManyToOne(targetEntity: Program::class)]
    #[ORM\JoinColumn(name: 'program_id', nullable: true)]
    private ?Program $program = null;

    #[ORM\Column(length: 20, enumType: FeedbackAudience::class)]
    private FeedbackAudience $audience = FeedbackAudience::Everyone;

    #[ORM\Column(length: 20, enumType: FeedbackTheme::class)]
    private FeedbackTheme $theme = FeedbackTheme::Horizon;

    #[ORM\Column(name: 'opens_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $opensAt;

    #[ORM\Column(name: 'closes_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $closesAt;

    // What the live screens compare: moved by every answer, hidden message and correction.
    #[ORM\Column]
    private int $revision = 0;

    /** @var Collection<int, FeedbackElement> */
    #[ORM\OneToMany(mappedBy: 'feedback', targetEntity: FeedbackElement::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $elements;

    /**
     * The colleagues who work on it like its author. The table keeps its first name, from when they
     * only read the results.
     *
     * @var Collection<int, User>
     */
    #[ORM\ManyToMany(targetEntity: User::class)]
    #[ORM\JoinTable(name: 'feedback_reader')]
    private Collection $sharedWith;

    /** @param string $publicCode of /feedback/{code}: given at creation (FeedbackPublicCodes), kept for good */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
        private User $owner,
        #[ORM\Column(name: 'public_code', length: 8)]
        private string $publicCode,
    ) {
        $this->createdBy = $owner;
        $this->opensAt = new \DateTimeImmutable();
        $this->closesAt = $this->opensAt->modify('+1 day');
        $this->elements = new ArrayCollection();
        $this->sharedWith = new ArrayCollection();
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

    public function getPublicCode(): string
    {
        return $this->publicCode;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getPublicTitle(): ?string
    {
        return $this->publicTitle;
    }

    public function setPublicTitle(?string $publicTitle): static
    {
        $this->publicTitle = $publicTitle;

        return $this;
    }

    /** What the public reads - the welcome, the projected screen, the poster, the browser's tab. */
    public function displayTitle(): string
    {
        return $this->publicTitle ?? $this->name;
    }

    public function isWelcomeEnabled(): bool
    {
        return $this->welcomeEnabled;
    }

    public function setWelcomeEnabled(bool $welcomeEnabled): static
    {
        $this->welcomeEnabled = $welcomeEnabled;

        return $this;
    }

    public function getWelcomeText(): ?string
    {
        return $this->welcomeText;
    }

    public function setWelcomeText(?string $welcomeText): static
    {
        $this->welcomeText = $welcomeText;

        return $this;
    }

    public function getThanks(): string
    {
        return $this->thanks;
    }

    public function setThanks(string $thanks): static
    {
        $this->thanks = $thanks;

        return $this;
    }

    public function getProgram(): ?Program
    {
        return $this->program;
    }

    public function setProgram(?Program $program): static
    {
        $this->program = $program;

        return $this;
    }

    public function getAudience(): FeedbackAudience
    {
        return $this->audience;
    }

    public function setAudience(FeedbackAudience $audience): static
    {
        $this->audience = $audience;

        return $this;
    }

    /** Answered by the signed-in students of the class, once each. */
    public function isReservedToProgram(): bool
    {
        return FeedbackAudience::Program === $this->audience;
    }

    public function getTheme(): FeedbackTheme
    {
        return $this->theme;
    }

    public function setTheme(FeedbackTheme $theme): static
    {
        $this->theme = $theme;

        return $this;
    }

    public function getOpensAt(): \DateTimeImmutable
    {
        return $this->opensAt;
    }

    public function getClosesAt(): \DateTimeImmutable
    {
        return $this->closesAt;
    }

    public function setPeriod(\DateTimeImmutable $opensAt, \DateTimeImmutable $closesAt): static
    {
        $this->opensAt = $opensAt;
        $this->closesAt = $closesAt;

        return $this;
    }

    public function statusAt(\DateTimeImmutable $now): FeedbackStatus
    {
        return FeedbackSchedule::status($this->opensAt, $this->closesAt, $now);
    }

    public function getRevision(): int
    {
        return $this->revision;
    }

    /** @return list<FeedbackElement> in the order they are asked */
    public function getElements(): array
    {
        $elements = array_values($this->elements->toArray());
        usort($elements, static fn (FeedbackElement $a, FeedbackElement $b): int => $a->getPosition() <=> $b->getPosition());

        return $elements;
    }

    public function addElement(FeedbackElement $element): static
    {
        if (!$this->elements->contains($element)) {
            $this->elements->add($element);
        }

        return $this;
    }

    public function removeElement(FeedbackElement $element): static
    {
        $this->elements->removeElement($element);

        return $this;
    }

    /** @return list<User> */
    public function getSharedWith(): array
    {
        return array_values($this->sharedWith->toArray());
    }

    /**
     * The whole list of colleagues, in place of the one before: an empty one stops the sharing.
     *
     * @param iterable<User> $colleagues
     */
    public function shareWith(iterable $colleagues): static
    {
        $this->sharedWith->clear();
        foreach ($colleagues as $colleague) {
            if (!$this->isOpenTo($colleague)) {
                $this->sharedWith->add($colleague);
            }
        }

        return $this;
    }

    /** Whether this person works on it: its author, or a colleague it is shared with. */
    public function isOpenTo(User $user): bool
    {
        return $this->isOwnedBy($user)
            || $this->sharedWith->exists(static fn (int $key, User $colleague): bool => $colleague === $user || (null !== $user->getId() && $colleague->getId() === $user->getId()));
    }
}
