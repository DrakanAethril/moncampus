<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use App\Entity\FeedbackElement;
use App\Enum\FeedbackElementType;

/**
 * The answers as a CSV: one line per questionnaire, one column per element, in the random order of
 * the responses - never the one they came in. Semicolons and a UTF-8 BOM, like every export of this
 * repository: it is opened in Excel, in French.
 *
 * The texts come from anybody holding the link, so a cell a spreadsheet would run as a formula is
 * written behind an apostrophe.
 *
 * @phpstan-import-type FeedbackAnswerRow from FeedbackResults
 */
final class FeedbackCsvExporter
{
    /**
     * @param list<FeedbackElement>                                             $elements
     * @param list<array{displayKey: string, answeredOn: \DateTimeImmutable}>   $responses
     * @param list<FeedbackAnswerRow>                                           $answers
     */
    public function export(array $elements, array $responses, array $answers): string
    {
        $given = [];
        foreach ($answers as $answer) {
            $given[$answer['displayKey']][$answer['elementId']] = $answer;
        }

        $rows = [['Jour', ...array_map(static fn (FeedbackElement $element): string => $element->getQuestion(), $elements)]];
        foreach ($responses as $response) {
            $rows[] = [
                $response['answeredOn']->format('d/m/Y'),
                ...array_map(fn (FeedbackElement $element): string => $this->cell($element, $given[$response['displayKey']][(int) $element->getId()] ?? null), $elements),
            ];
        }

        return "\u{FEFF}".implode('', array_map(fn (array $row): string => implode(';', array_map($this->escape(...), $row))."\r\n", $rows));
    }

    /** @param FeedbackAnswerRow|null $answer */
    private function cell(FeedbackElement $element, ?array $answer): string
    {
        if (null === $answer) {
            return '';
        }
        if ($answer['masked']) {
            return '(message masqué)';
        }
        if (null !== $answer['number']) {
            return (string) $answer['number'];
        }
        if (null === $answer['picks']) {
            return (string) $answer['text'];
        }

        $labels = array_column($element->getSettings()->options, 'label', 'id');
        $picked = array_map(static fn (string $id): string => $labels[$id] ?? '', $answer['picks']);

        // A Top X is an order: « 1. … » says so in a cell that sorting would otherwise flatten.
        return implode(', ', FeedbackElementType::Top === $element->getType()
            ? array_map(static fn (int $rank, string $label): string => ($rank + 1).'. '.$label, array_keys($picked), $picked)
            : $picked);
    }

    private function escape(string $value): string
    {
        $line = str_replace(["\r\n", "\n", "\r"], ' ', $value);

        return '"'.str_replace('"', '""', 1 === preg_match('/^[=+\-@\t]/', $line) ? "'".$line : $line).'"';
    }
}
