<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use App\Entity\FeedbackElement;
use App\Enum\FeedbackElementType;

/**
 * The figures of a feedback - pure (design/validated/feedback.md §3 and §6). Shares are computed on
 * the people who answered *that* element, never on everybody who answered the feedback; a multiple
 * choice's therefore add up to more than 100 %.
 *
 * Below MIN_RESPONSES, the screens and the exports show how many answered and nothing else: with
 * two answers, whoever was in the room guesses whose is whose.
 *
 * @phpstan-type FeedbackAnswerRow array{id: int, elementId: int, displayKey: string, number: int|null, text: string|null, picks: list<string>|null, masked: bool}
 */
final class FeedbackResults
{
    public const int MIN_RESPONSES = 3;

    /**
     * @param list<FeedbackElement>   $elements
     * @param list<FeedbackAnswerRow> $rows
     *
     * @return list<FeedbackElementResult>
     */
    public function of(array $elements, array $rows): array
    {
        $byElement = [];
        foreach ($rows as $row) {
            $byElement[$row['elementId']][] = $row;
        }

        return array_map(
            fn (FeedbackElement $element): FeedbackElementResult => $this->result($element, $byElement[(int) $element->getId()] ?? []),
            $elements,
        );
    }

    /** @param list<FeedbackAnswerRow> $rows */
    private function result(FeedbackElement $element, array $rows): FeedbackElementResult
    {
        return match ($element->getType()) {
            FeedbackElementType::Rating, FeedbackElementType::Stars => $this->scale($element, $rows),
            FeedbackElementType::Choice, FeedbackElementType::Multi => $this->options($element, $rows),
            FeedbackElementType::Top => $this->ranking($element, $rows),
            FeedbackElementType::Text => $this->messages($element, $rows),
        };
    }

    /** @param list<FeedbackAnswerRow> $rows */
    private function scale(FeedbackElement $element, array $rows): FeedbackElementResult
    {
        $counts = array_fill(1, (int) $element->getType()->scale(), 0);
        $sum = 0;
        foreach ($rows as $row) {
            $number = (int) $row['number'];
            if (isset($counts[$number])) {
                ++$counts[$number];
                $sum += $number;
            }
        }

        $answered = array_sum($counts);
        $bars = [];
        foreach ($counts as $number => $count) {
            $bars[] = new FeedbackBar((string) $number, $count, $this->percent($count, $answered), $this->percent($count, max($counts)));
        }

        return new FeedbackElementResult($element, $answered, $answered > 0 ? round($sum / $answered, 1) : null, $bars);
    }

    /** @param list<FeedbackAnswerRow> $rows */
    private function options(FeedbackElement $element, array $rows): FeedbackElementResult
    {
        $options = $element->getSettings()->options;
        $counts = array_fill_keys(array_column($options, 'id'), 0);
        foreach ($rows as $row) {
            foreach ($row['picks'] ?? [] as $pick) {
                if (isset($counts[$pick])) {
                    ++$counts[$pick];
                }
            }
        }

        $bars = array_map(fn (array $option): FeedbackBar => new FeedbackBar(
            $option['label'],
            $counts[$option['id']],
            $this->percent($counts[$option['id']], \count($rows)),
            $this->percent($counts[$option['id']], [] !== $counts ? max($counts) : 0),
        ), $options);

        // A single choice is often a scale in words (« trop lent, adapté, trop rapide »): it keeps
        // its author's order. A multiple one is a list, read from the most ticked down.
        if (FeedbackElementType::Multi === $element->getType()) {
            usort($bars, static fn (FeedbackBar $a, FeedbackBar $b): int => $b->count <=> $a->count);
        }

        return new FeedbackElementResult($element, \count($rows), bars: $bars);
    }

    /**
     * A Top X: the first pick is worth X points, the last one 1. Equal points go to the most often
     * first, then to the author's order (usort() is stable).
     *
     * @param list<FeedbackAnswerRow> $rows
     */
    private function ranking(FeedbackElement $element, array $rows): FeedbackElementResult
    {
        $settings = $element->getSettings();
        $points = $first = $counts = array_fill_keys($settings->optionIds(), 0);
        foreach ($rows as $row) {
            foreach ($row['picks'] ?? [] as $rank => $pick) {
                if (!isset($points[$pick])) {
                    continue;
                }
                $points[$pick] += max(0, (int) $settings->top - $rank);
                ++$counts[$pick];
                $first[$pick] += 0 === $rank ? 1 : 0;
            }
        }

        $bars = array_map(fn (array $option): FeedbackBar => new FeedbackBar(
            $option['label'],
            $counts[$option['id']],
            $this->percent($counts[$option['id']], \count($rows)),
            $this->percent($points[$option['id']], max($points)),
            $points[$option['id']],
            $first[$option['id']],
        ), $settings->options);
        usort($bars, static fn (FeedbackBar $a, FeedbackBar $b): int => [$b->points, $b->first] <=> [$a->points, $a->first]);

        return new FeedbackElementResult($element, \count($rows), bars: $bars);
    }

    /**
     * Sorted by the response's random key: the order they came in is not shown.
     *
     * @param list<FeedbackAnswerRow> $rows
     */
    private function messages(FeedbackElement $element, array $rows): FeedbackElementResult
    {
        usort($rows, static fn (array $a, array $b): int => $a['displayKey'] <=> $b['displayKey']);

        return new FeedbackElementResult($element, \count($rows), messages: array_map(
            static fn (array $row): FeedbackMessage => new FeedbackMessage($row['id'], (string) $row['text'], $row['masked']),
            $rows,
        ));
    }

    private function percent(int $part, int $whole): int
    {
        return $whole > 0 ? (int) round($part / $whole * 100) : 0;
    }
}
