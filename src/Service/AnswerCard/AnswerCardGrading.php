<?php

declare(strict_types=1);

namespace App\Service\AnswerCard;

use App\Entity\AnswerCardSession;
use App\Entity\Topic;
use App\Enum\AnswerCardCountedVote;
use App\Enum\AnswerCardMissedCard;

/** How a session is marked: asked at launch when it is graded, and again when the marks are made. */
final readonly class AnswerCardGrading
{
    public const float MAX_SCALE = 100.0;
    public const float MAX_COEFFICIENT = 20.0;

    public function __construct(
        public ?Topic $topic = null,
        public float $scale = AnswerCardSession::DEFAULT_SCALE,
        public float $coefficient = AnswerCardSession::DEFAULT_COEFFICIENT,
        public AnswerCardCountedVote $countedVote = AnswerCardCountedVote::First,
        public AnswerCardMissedCard $missedCard = AnswerCardMissedCard::Wrong,
    ) {
    }

    public static function ofSession(AnswerCardSession $session): self
    {
        return new self($session->getTopic(), $session->getScale(), $session->getCoefficient(), $session->getCountedVote(), $session->getMissedCard());
    }

    public function applyTo(AnswerCardSession $session): void
    {
        $session->setGrading(true, $this->topic, $this->scale, $this->coefficient, $this->countedVote, $this->missedCard);
    }

    public function isValid(): bool
    {
        return $this->scale >= 1.0 && $this->scale <= self::MAX_SCALE && $this->coefficient > 0.0 && $this->coefficient <= self::MAX_COEFFICIENT;
    }
}
