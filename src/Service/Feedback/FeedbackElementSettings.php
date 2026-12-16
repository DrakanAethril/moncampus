<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use App\Enum\FeedbackElementType;

/**
 * The settings of one element, as FeedbackElement::$settings stores them: the only reader of that
 * JSON. An option carries a local id that never changes once given - correcting its label leaves
 * every answer already recorded pointing at it.
 *
 * @phpstan-type FeedbackOption array{id: string, label: string}
 * @phpstan-type FeedbackSettingsRow array{low?: string, high?: string, words?: list<string>, options?: list<FeedbackOption>, max?: int, top?: int}
 */
final readonly class FeedbackElementSettings
{
    /**
     * @param list<string>         $words   one word per star, 1 to 5
     * @param list<FeedbackOption> $options
     * @param int|null             $max     a multiple choice's ceiling, null for none
     * @param int|null             $top     how many a Top X asks for
     */
    private function __construct(
        public string $low = '',
        public string $high = '',
        public array $words = [],
        public array $options = [],
        public ?int $max = null,
        public ?int $top = null,
    ) {
    }

    /** @param array<array-key, mixed> $row */
    public static function fromArray(array $row): self
    {
        $words = [];
        foreach (\is_array($row['words'] ?? null) ? $row['words'] : [] as $word) {
            $words[] = \is_scalar($word) ? (string) $word : '';
        }

        $options = [];
        foreach (\is_array($row['options'] ?? null) ? $row['options'] : [] as $option) {
            if (\is_array($option) && \is_scalar($option['id'] ?? null) && \is_scalar($option['label'] ?? null)) {
                $options[] = ['id' => (string) $option['id'], 'label' => (string) $option['label']];
            }
        }

        return new self(
            \is_scalar($row['low'] ?? null) ? (string) $row['low'] : '',
            \is_scalar($row['high'] ?? null) ? (string) $row['high'] : '',
            $words,
            $options,
            is_numeric($row['max'] ?? null) && (int) $row['max'] > 0 ? (int) $row['max'] : null,
            is_numeric($row['top'] ?? null) && (int) $row['top'] > 0 ? (int) $row['top'] : null,
        );
    }

    /**
     * Only what this type uses: a rating keeps no options, a text keeps nothing.
     *
     * @return FeedbackSettingsRow
     */
    public function toArray(FeedbackElementType $type): array
    {
        return match ($type) {
            FeedbackElementType::Rating => ['low' => $this->low, 'high' => $this->high],
            FeedbackElementType::Stars => ['words' => $this->words],
            FeedbackElementType::Choice => ['options' => $this->options],
            FeedbackElementType::Multi => ['options' => $this->options] + (null !== $this->max ? ['max' => $this->max] : []),
            FeedbackElementType::Top => ['options' => $this->options, 'top' => $this->top ?? 3],
            FeedbackElementType::Text => [],
        };
    }

    /** @return list<string> */
    public function optionIds(): array
    {
        return array_column($this->options, 'id');
    }
}
