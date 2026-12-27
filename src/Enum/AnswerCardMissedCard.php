<?php

declare(strict_types=1);

namespace App\Enum;

/** What a card nobody read on a question is worth: a wrong answer, or a question that does not count. */
enum AnswerCardMissedCard: string
{
    case Wrong = 'wrong';
    case Ignored = 'ignored';

    public function labelKey(): string
    {
        return match ($this) {
            self::Wrong => 'answerCardMissedWrongLabel',
            self::Ignored => 'answerCardMissedIgnoredLabel',
        };
    }
}
