<?php

declare(strict_types=1);

namespace App\Service\AnswerCard;

use App\Entity\AnswerCardQuestion;
use App\Entity\AnswerCardSession;

/**
 * A running session as its two screens draw it. `$options[…]['names']`, `$missing` and `$called`'s
 * letter are for the teacher's controls: the projected stage never prints them.
 *
 * @phpstan-type AnswerCardUnitView array{rank: int, label: string, members: string, card: int, state: 'absent'|'read'|'waiting'}
 * @phpstan-type AnswerCardOptionView array{letter: string, text: string, count: int, percent: int, firstPercent: ?int, right: bool, names: list<string>}
 */
final readonly class AnswerCardView
{
    /**
     * @param ?int                                                    $total  how many questions a quiz has, null for flash ones
     * @param list<AnswerCardUnitView>                                $units
     * @param list<AnswerCardOptionView>                              $options
     * @param array{label: string, speaker: string, letter: string}|null $called
     */
    public function __construct(
        public AnswerCardSession $session,
        public AnswerCardQuestion $question,
        public ?int $total,
        public array $units,
        public array $options,
        public ?array $called,
    ) {
    }

    public function number(): int
    {
        return $this->session->getPosition() + 1;
    }

    public function isLast(): bool
    {
        return null !== $this->total && $this->number() >= $this->total;
    }

    /** @return list<AnswerCardUnitView> */
    public function unitsIn(string $state): array
    {
        return array_values(array_filter($this->units, static fn (array $unit): bool => $state === $unit['state']));
    }

    public function readCount(): int
    {
        return \count($this->unitsIn('read'));
    }

    public function expectedCount(): int
    {
        return \count($this->units) - \count($this->unitsIn('absent'));
    }

    /** Letters alone on the board: the question and its answers were said aloud. */
    public function showsLettersOnly(): bool
    {
        return [] === array_filter($this->options, static fn (array $option): bool => '' !== $option['text']);
    }
}
