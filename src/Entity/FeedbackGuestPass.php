<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * « This browser has answered », for a feedback open to everyone: the SHA-256 of the cookie's token,
 * and nothing that leads to the response it goes with. The key is the pair itself rather than a
 * counter, so that the order of these rows says nothing either - a counter here and one on the
 * responses would be matched line for line.
 */
#[ORM\Entity]
#[ORM\Table(name: 'feedback_guest_pass')]
class FeedbackGuestPass
{
    public function __construct(
        #[ORM\Id]
        #[ORM\ManyToOne(targetEntity: Feedback::class)]
        #[ORM\JoinColumn(name: 'feedback_id', nullable: false, onDelete: 'CASCADE')]
        private Feedback $feedback,
        #[ORM\Id]
        #[ORM\Column(name: 'token_hash', length: 64)]
        private string $tokenHash,
    ) {
    }

    public function getFeedback(): Feedback
    {
        return $this->feedback;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }
}
