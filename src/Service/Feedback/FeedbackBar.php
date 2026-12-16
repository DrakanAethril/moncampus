<?php

declare(strict_types=1);

namespace App\Service\Feedback;

/** One line of an element's results: a score, a star or an option, and how many gave it. */
final readonly class FeedbackBar
{
    /**
     * @param int $share  of the people who answered this element, in percent
     * @param int $length of the bar drawn, in percent of the longest one
     * @param int $points a Top X only: X for a first place, 1 for the last
     * @param int $first  a Top X only: how often it was picked first
     */
    public function __construct(
        public string $label,
        public int $count,
        public int $share,
        public int $length,
        public int $points = 0,
        public int $first = 0,
    ) {
    }
}
