<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\FeedbackResponseRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One questionnaire sent. **It names nobody and cannot be made to** (design/validated/feedback.md §6):
 * no account, no address, no browser, the day and never the hour. Whoever answered is remembered
 * elsewhere - FeedbackGuestPass, FeedbackParticipation - and those rows carry neither a date, nor an
 * order, nor a link to this one.
 *
 * `$displayKey` is random: screens and exports sort by it, so that the order answers came in is not
 * readable either. Written by App\Service\Feedback\FeedbackRecorder, its only door.
 */
#[ORM\Entity(repositoryClass: FeedbackResponseRepository::class)]
#[ORM\Table(name: 'feedback_response')]
#[ORM\UniqueConstraint(name: 'uniq_feedback_response_submission', columns: ['submission_key'])]
class FeedbackResponse
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'display_key', length: 16)]
    private string $displayKey;

    /** @param string $submissionKey drawn by the respondent's browser: the same questionnaire sent twice is one response */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: Feedback::class)]
        #[ORM\JoinColumn(name: 'feedback_id', nullable: false, onDelete: 'CASCADE')]
        private Feedback $feedback,
        #[ORM\Column(name: 'submission_key', length: 36)]
        private string $submissionKey,
        #[ORM\Column(name: 'answered_on', type: Types::DATE_IMMUTABLE)]
        private \DateTimeImmutable $answeredOn,
    ) {
        $this->displayKey = bin2hex(random_bytes(8));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFeedback(): Feedback
    {
        return $this->feedback;
    }

    public function getSubmissionKey(): string
    {
        return $this->submissionKey;
    }

    public function getDisplayKey(): string
    {
        return $this->displayKey;
    }

    public function getAnsweredOn(): \DateTimeImmutable
    {
        return $this->answeredOn;
    }
}
