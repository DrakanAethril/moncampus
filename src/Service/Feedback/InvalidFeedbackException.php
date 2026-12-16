<?php

declare(strict_types=1);

namespace App\Service\Feedback;

/** The whole document is refused, nothing was changed, and every problem is named. */
final class InvalidFeedbackException extends \RuntimeException
{
    /** @param non-empty-list<FeedbackProblem> $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct('Invalid feedback: '.implode(', ', array_map(static fn (FeedbackProblem $problem): string => $problem->field.' '.$problem->messageKey, $problems)));
    }
}
