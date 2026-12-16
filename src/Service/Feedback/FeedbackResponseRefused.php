<?php

declare(strict_types=1);

namespace App\Service\Feedback;

/** Nothing of the questionnaire was recorded; the refusal says why. */
final class FeedbackResponseRefused extends \RuntimeException
{
    public function __construct(public readonly FeedbackRefusal $refusal, string $detail = '')
    {
        parent::__construct('' !== $detail ? $detail : $refusal->value);
    }
}
