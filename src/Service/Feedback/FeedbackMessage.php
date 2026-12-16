<?php

declare(strict_types=1);

namespace App\Service\Feedback;

/** One free text, with the id « Masquer » names. */
final readonly class FeedbackMessage
{
    public function __construct(public int $answerId, public string $text, public bool $hidden)
    {
    }
}
