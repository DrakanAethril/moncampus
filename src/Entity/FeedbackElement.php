<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\FeedbackElementType;
use App\Service\Feedback\FeedbackElementSettings;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One question of a feedback - one screen on the respondent's phone. What its type needs beyond the
 * question is a JSON document read by FeedbackElementSettings alone.
 *
 * @phpstan-import-type FeedbackSettingsRow from FeedbackElementSettings
 */
#[ORM\Entity]
#[ORM\Table(name: 'feedback_element')]
class FeedbackElement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position = 0;

    #[ORM\Column(length: 300)]
    private string $question = '';

    #[ORM\Column]
    private bool $required = true;

    /** @var FeedbackSettingsRow */
    #[ORM\Column(type: Types::JSON)]
    private array $settings = [];

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Feedback::class, inversedBy: 'elements')]
        #[ORM\JoinColumn(name: 'feedback_id', nullable: false, onDelete: 'CASCADE')]
        private Feedback $feedback,
        #[ORM\Column(length: 20, enumType: FeedbackElementType::class)]
        private FeedbackElementType $type,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFeedback(): Feedback
    {
        return $this->feedback;
    }

    public function getType(): FeedbackElementType
    {
        return $this->type;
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

    public function getQuestion(): string
    {
        return $this->question;
    }

    public function setQuestion(string $question): static
    {
        $this->question = $question;

        return $this;
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    public function setRequired(bool $required): static
    {
        $this->required = $required;

        return $this;
    }

    public function getSettings(): FeedbackElementSettings
    {
        return FeedbackElementSettings::fromArray($this->settings);
    }

    public function setSettings(FeedbackElementSettings $settings): static
    {
        $this->settings = $settings->toArray($this->type);

        return $this;
    }
}
