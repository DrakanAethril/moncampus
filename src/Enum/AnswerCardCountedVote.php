<?php

declare(strict_types=1);

namespace App\Enum;

/** Which vote makes the mark when a question was voted on twice (design/validated/answer-cards.md). */
enum AnswerCardCountedVote: string
{
    case First = 'first';
    case Last = 'last';

    public function labelKey(): string
    {
        return match ($this) {
            self::First => 'answerCardCountedFirstLabel',
            self::Last => 'answerCardCountedLastLabel',
        };
    }
}
