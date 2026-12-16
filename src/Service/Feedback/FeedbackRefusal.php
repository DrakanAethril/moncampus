<?php

declare(strict_types=1);

namespace App\Service\Feedback;

/** Why a questionnaire was not recorded - what the respondent's page turns into a screen. */
enum FeedbackRefusal: string
{
    case NotOpen = 'not_open';
    case Closed = 'closed';
    case AlreadyAnswered = 'already_answered';
    case SignInNeeded = 'sign_in_needed';
    case NotInProgram = 'not_in_program';
    // One of the answers cannot be: the questionnaire changed under the respondent, or was made up.
    case Impossible = 'impossible';
    case TooMany = 'too_many';

    public function httpStatus(): int
    {
        return match ($this) {
            self::NotOpen, self::Closed, self::AlreadyAnswered => 409,
            self::SignInNeeded => 401,
            self::NotInProgram => 403,
            self::Impossible => 422,
            self::TooMany => 429,
        };
    }
}
