<?php

declare(strict_types=1);

namespace App\Enum;

/** Who may answer a feedback: whoever holds the link, or the signed-in students of its class. */
enum FeedbackAudience: string
{
    case Everyone = 'everyone';
    case Program = 'program';

    public function labelKey(): string
    {
        return match ($this) {
            self::Everyone => 'feedbackAudienceEveryoneLabel',
            self::Program => 'feedbackAudienceProgramLabel',
        };
    }
}
