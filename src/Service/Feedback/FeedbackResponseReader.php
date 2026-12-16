<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use App\Entity\FeedbackElement;
use App\Enum\FeedbackElementType;

/**
 * Reads what a respondent's page sent against the elements asked - pure (design/validated/feedback.md
 * §5). The whole questionnaire is refused at its first impossible value: the page only ever sends
 * possible ones, so anything else is a questionnaire that changed under it, or a script.
 *
 * An element left unanswered is simply absent from the result; a required one is a refusal, and so is
 * a questionnaire where everything was skipped: it would count as somebody's opinion.
 */
final class FeedbackResponseReader
{
    public const int TEXT_LENGTH = 500;

    /**
     * @param list<FeedbackElement>   $elements
     * @param array<array-key, mixed> $answers  by element id: a number, a text, or a list of option ids
     *
     * @return list<FeedbackGivenAnswer>
     */
    public function read(array $elements, array $answers): array
    {
        $given = [];
        foreach ($elements as $element) {
            $id = (int) $element->getId();
            $answer = $this->answer($element, $answers[$id] ?? null);
            unset($answers[$id]);

            if (null !== $answer) {
                $given[] = $answer;
            } elseif ($element->isRequired()) {
                throw $this->impossible($element, 'is required');
            }
        }

        if ([] !== $answers) {
            throw new FeedbackResponseRefused(FeedbackRefusal::Impossible, 'Unknown element '.array_key_first($answers).'.');
        }

        if ([] === $given) {
            throw new FeedbackResponseRefused(FeedbackRefusal::Impossible, 'Nothing was answered.');
        }

        return $given;
    }

    private function answer(FeedbackElement $element, mixed $value): ?FeedbackGivenAnswer
    {
        if (null === $value || '' === $value || [] === $value) {
            return null;
        }

        return match ($element->getType()) {
            FeedbackElementType::Rating, FeedbackElementType::Stars => new FeedbackGivenAnswer($element, number: $this->number($element, $value)),
            FeedbackElementType::Text => $this->text($element, $value),
            FeedbackElementType::Choice, FeedbackElementType::Multi, FeedbackElementType::Top => new FeedbackGivenAnswer($element, picks: $this->picks($element, $value)),
        };
    }

    private function number(FeedbackElement $element, mixed $value): int
    {
        if (!\is_int($value) || $value < 1 || $value > $element->getType()->scale()) {
            throw $this->impossible($element, 'takes a whole number of its scale');
        }

        return $value;
    }

    private function text(FeedbackElement $element, mixed $value): ?FeedbackGivenAnswer
    {
        if (!\is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw $this->impossible($element, 'takes a text');
        }

        // Line breaks are the respondent's; the other control characters are nobody's.
        $text = trim((string) preg_replace('/[^\P{C}\n]/u', '', str_replace(["\r\n", "\r"], "\n", $value)));
        if (mb_strlen($text) > self::TEXT_LENGTH) {
            throw $this->impossible($element, 'is too long');
        }

        return '' !== $text ? new FeedbackGivenAnswer($element, text: $text) : null;
    }

    /** @return list<string> */
    private function picks(FeedbackElement $element, mixed $value): array
    {
        $settings = $element->getSettings();
        $known = $settings->optionIds();
        $picks = [];
        foreach (\is_array($value) ? $value : [null] as $pick) {
            if (!\is_string($pick) || !\in_array($pick, $known, true) || \in_array($pick, $picks, true)) {
                throw $this->impossible($element, 'picks an option it does not have, or twice the same');
            }
            $picks[] = $pick;
        }

        $possible = match ($element->getType()) {
            FeedbackElementType::Choice => 1 === \count($picks),
            FeedbackElementType::Top => \count($picks) === $settings->top,
            default => null === $settings->max || \count($picks) <= $settings->max,
        };
        if (!$possible) {
            throw $this->impossible($element, 'has the wrong number of picks');
        }

        return $picks;
    }

    private function impossible(FeedbackElement $element, string $why): FeedbackResponseRefused
    {
        return new FeedbackResponseRefused(FeedbackRefusal::Impossible, \sprintf('Element %d %s.', (int) $element->getId(), $why));
    }
}
