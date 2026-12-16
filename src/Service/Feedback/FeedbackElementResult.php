<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use App\Entity\FeedbackElement;

/** What everybody answered to one element, ready to be drawn. */
final readonly class FeedbackElementResult
{
    /**
     * @param int                   $answered how many answered it - what every share is computed on
     * @param float|null            $average  rating and stars, one decimal
     * @param list<FeedbackBar>     $bars
     * @param list<FeedbackMessage> $messages the hidden ones included, for the author to bring back
     */
    public function __construct(
        public FeedbackElement $element,
        public int $answered,
        public ?float $average = null,
        public array $bars = [],
        public array $messages = [],
    ) {
    }

    /** @return list<FeedbackMessage> */
    public function shownMessages(): array
    {
        return array_values(array_filter($this->messages, static fn (FeedbackMessage $message): bool => !$message->hidden));
    }

    /** @return list<FeedbackMessage> */
    public function hiddenMessages(): array
    {
        return array_values(array_filter($this->messages, static fn (FeedbackMessage $message): bool => $message->hidden));
    }
}
