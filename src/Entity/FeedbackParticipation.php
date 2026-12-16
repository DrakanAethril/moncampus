<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * « This student has answered », for a feedback reserved to a class: what makes it one answer per
 * person. It says who and never what: no date, no order - the key is the pair, see
 * FeedbackGuestPass - and no link to the response written in the same transaction.
 */
#[ORM\Entity]
#[ORM\Table(name: 'feedback_participation')]
class FeedbackParticipation
{
    public function __construct(
        #[ORM\Id]
        #[ORM\ManyToOne(targetEntity: Feedback::class)]
        #[ORM\JoinColumn(name: 'feedback_id', nullable: false, onDelete: 'CASCADE')]
        private Feedback $feedback,
        #[ORM\Id]
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'user_id', nullable: false)]
        private User $user,
    ) {
    }

    public function getFeedback(): Feedback
    {
        return $this->feedback;
    }

    public function getUser(): User
    {
        return $this->user;
    }
}
