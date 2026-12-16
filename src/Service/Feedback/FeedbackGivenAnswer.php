<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use App\Entity\FeedbackElement;

/** What a questionnaire says about one element, once FeedbackResponseReader has found it possible. */
final readonly class FeedbackGivenAnswer
{
    /** @param list<string>|null $picks option ids, in the order picked */
    public function __construct(
        public FeedbackElement $element,
        public ?int $number = null,
        public ?string $text = null,
        public ?array $picks = null,
    ) {
    }
}
