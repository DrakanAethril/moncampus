<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * What one questionnaire answered to one element: a number (rating, stars), a text, or the ids of the
 * options picked - in the order they were picked, which is the whole answer of a Top X. An element
 * passed has no row.
 *
 * `$hidden` takes a text out of the screens and the exports; the answer stays counted.
 */
#[ORM\Entity]
#[ORM\Table(name: 'feedback_answer')]
#[ORM\UniqueConstraint(name: 'uniq_feedback_answer_response_element', columns: ['response_id', 'element_id'])]
class FeedbackAnswer
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private bool $hidden = false;

    /** @param list<string>|null $picks */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: FeedbackResponse::class)]
        #[ORM\JoinColumn(name: 'response_id', nullable: false, onDelete: 'CASCADE')]
        private FeedbackResponse $response,
        #[ORM\ManyToOne(targetEntity: FeedbackElement::class)]
        #[ORM\JoinColumn(name: 'element_id', nullable: false, onDelete: 'CASCADE')]
        private FeedbackElement $element,
        #[ORM\Column(type: Types::SMALLINT, nullable: true)]
        private ?int $number = null,
        #[ORM\Column(length: 500, nullable: true)]
        private ?string $text = null,
        #[ORM\Column(type: Types::JSON, nullable: true)]
        private ?array $picks = null,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getResponse(): FeedbackResponse
    {
        return $this->response;
    }

    public function getElement(): FeedbackElement
    {
        return $this->element;
    }

    public function getNumber(): ?int
    {
        return $this->number;
    }

    public function getText(): ?string
    {
        return $this->text;
    }

    /** @return list<string>|null */
    public function getPicks(): ?array
    {
        return $this->picks;
    }

    public function isHidden(): bool
    {
        return $this->hidden;
    }

    public function setHidden(bool $hidden): static
    {
        $this->hidden = $hidden;

        return $this;
    }
}
