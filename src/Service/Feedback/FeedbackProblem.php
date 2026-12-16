<?php

declare(strict_types=1);

namespace App\Service\Feedback;

/**
 * What keeps a feedback from being saved: the field it is about - `name`, `closesAt`, `elements`, or
 * `elements.2` for the third one - and the sentence shown beside it.
 */
final readonly class FeedbackProblem
{
    /** @param array<string, string|int> $parameters */
    public function __construct(public string $field, public string $messageKey, public array $parameters = [])
    {
    }
}
