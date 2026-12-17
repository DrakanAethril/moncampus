<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use App\Entity\Feedback;
use App\Entity\FeedbackElement;
use App\Entity\Program;
use App\Entity\User;
use App\Enum\FeedbackAudience;
use App\Enum\FeedbackElementType;
use App\Enum\FeedbackTheme;
use App\Repository\FeedbackResponseRepository;
use App\Service\JsonRequestPayload;

/**
 * Writes a feedback from the document its editor sends - whole, or not at all: every problem is
 * found first, and an invalid document changes nothing (InvalidFeedbackException).
 *
 * **The structure freezes with the first answer** (design/validated/feedback.md §7): types, options,
 * order, X, ceilings, « obligatoire » and who may answer are then read from what is stored, whatever
 * was posted; only wording, dates, theme and messages move. Duplicating is the way out.
 *
 * **The name and the class are the author's**: written by a colleague it is shared with, they are read
 * from what is stored too.
 *
 * Never flushes.
 *
 * @phpstan-import-type FeedbackOption from FeedbackElementSettings
 *
 * @phpstan-type ElementDraft array{source: FeedbackElement|null, type: FeedbackElementType, question: string, required: bool, settings: FeedbackElementSettings}
 */
class FeedbackWriter
{
    public const int MAX_ELEMENTS = 20;
    public const int QUESTION_LENGTH = 300;
    public const int OPTION_LENGTH = 120;
    public const int LABEL_LENGTH = 60;

    public function __construct(private readonly FeedbackResponseRepository $responses)
    {
    }

    public function isFrozen(Feedback $feedback): bool
    {
        return $this->responses->hasAny($feedback);
    }

    /**
     * @param list<Program> $programs the classes this person may file a feedback under
     *
     * @throws InvalidFeedbackException nothing was changed
     */
    public function write(Feedback $feedback, JsonRequestPayload $document, array $programs, User $by): void
    {
        $frozen = $this->isFrozen($feedback);
        $isOwner = $feedback->isOwnedBy($by);
        $problems = [];

        $name = $isOwner ? $this->line($document->string('name')) : $feedback->getName();
        if ('' === $name) {
            $problems[] = new FeedbackProblem('name', 'feedbackNameRequiredError');
        }
        $publicTitle = $this->line($document->string('publicTitle'));
        $welcomeText = $this->paragraphs($document->string('welcomeText'));
        $thanks = $this->paragraphs($document->string('thanks'));
        if ('' === $thanks) {
            $problems[] = new FeedbackProblem('thanks', 'feedbackThanksRequiredError');
        }
        foreach (['name' => [$name, 180], 'publicTitle' => [$publicTitle, 180], 'welcomeText' => [$welcomeText, 500], 'thanks' => [$thanks, 500]] as $field => [$value, $limit]) {
            if (mb_strlen($value) > $limit) {
                $problems[] = new FeedbackProblem($field, 'feedbackTooLongError', ['%limit%' => $limit]);
            }
        }

        $theme = FeedbackTheme::tryFrom($document->string('theme')) ?? FeedbackTheme::Horizon;

        $program = $isOwner ? $this->program($document->int('program'), $programs, $feedback->getProgram()) : $feedback->getProgram();
        $audience = FeedbackAudience::tryFrom($document->string('audience')) ?? FeedbackAudience::Everyone;
        if ($frozen) {
            $audience = $feedback->getAudience();
            $program = $feedback->isReservedToProgram() ? $feedback->getProgram() : $program;
        }
        if (FeedbackAudience::Program === $audience && null === $program) {
            $problems[] = new FeedbackProblem('program', 'feedbackProgramRequiredError');
        }

        $opensAt = $this->moment($document->string('opensAt'));
        $closesAt = $this->moment($document->string('closesAt'));
        if (null === $opensAt) {
            $problems[] = new FeedbackProblem('opensAt', 'feedbackOpensAtRequiredError');
        }
        if (null === $closesAt) {
            $problems[] = new FeedbackProblem('closesAt', 'feedbackClosesAtRequiredError');
        } elseif (null !== $opensAt && $closesAt <= $opensAt) {
            $problems[] = new FeedbackProblem('closesAt', 'feedbackClosesBeforeOpeningError');
        }

        $drafts = $frozen
            ? $this->rewordedElements($feedback, $document->objects('elements'), $problems)
            : $this->elements($feedback, $document->objects('elements'), $problems);

        if ([] !== $problems || null === $opensAt || null === $closesAt) {
            throw new InvalidFeedbackException([] !== $problems ? $problems : [new FeedbackProblem('closesAt', 'feedbackClosesAtRequiredError')]);
        }

        $feedback->setName($name)
            ->setPublicTitle('' !== $publicTitle ? $publicTitle : null)
            ->setWelcomeEnabled($document->bool('welcomeEnabled', true))
            ->setWelcomeText('' !== $welcomeText ? $welcomeText : null)
            ->setThanks($thanks)
            ->setTheme($theme)
            ->setProgram($program)
            ->setAudience($audience)
            ->setPeriod($opensAt, $closesAt);
        $this->apply($feedback, $drafts);

        if (null !== $feedback->getId()) {
            $this->touch($feedback, $by);
        }
    }

    public function openNow(Feedback $feedback, \DateTimeImmutable $now, User $by): void
    {
        if ($now < $feedback->getOpensAt()) {
            $feedback->setPeriod($this->minute($now), $feedback->getClosesAt());
            $this->touch($feedback, $by);
        }
    }

    public function closeNow(Feedback $feedback, \DateTimeImmutable $now, User $by): void
    {
        if ($now >= $feedback->getOpensAt() && $now < $feedback->getClosesAt()) {
            $feedback->setPeriod($feedback->getOpensAt(), $now);
            $this->touch($feedback, $by);
        }
    }

    public function extend(Feedback $feedback, \DateTimeImmutable $now, int $hours, User $by): void
    {
        $feedback->setPeriod($feedback->getOpensAt(), FeedbackSchedule::extended($feedback->getClosesAt(), $now, $hours));
        $this->touch($feedback, $by);
    }

    /** @param list<ElementDraft> $drafts in the order asked */
    private function apply(Feedback $feedback, array $drafts): void
    {
        $kept = array_column($drafts, 'source');
        foreach ($feedback->getElements() as $element) {
            if (!\in_array($element, $kept, true)) {
                $feedback->removeElement($element);
            }
        }

        foreach ($drafts as $position => $draft) {
            $element = $draft['source'];
            if (null === $element) {
                $element = new FeedbackElement($feedback, $draft['type']);
                $feedback->addElement($element);
            }
            $element->setPosition($position)
                ->setQuestion($draft['question'])
                ->setRequired($draft['required'])
                ->setSettings($draft['settings']);
        }
    }

    /**
     * @param list<JsonRequestPayload> $rows
     * @param list<FeedbackProblem>    $problems
     *
     * @return list<ElementDraft>
     */
    private function elements(Feedback $feedback, array $rows, array &$problems): array
    {
        if ([] === $rows || \count($rows) > self::MAX_ELEMENTS) {
            $problems[] = new FeedbackProblem('elements', [] === $rows ? 'feedbackNoElementError' : 'feedbackTooManyElementsError', ['%limit%' => self::MAX_ELEMENTS]);

            return [];
        }

        $stored = [];
        foreach ($feedback->getElements() as $element) {
            $stored[(int) $element->getId()] = $element;
        }

        $drafts = [];
        foreach ($rows as $index => $row) {
            $field = 'elements.'.$index;
            $type = FeedbackElementType::tryFrom($row->string('type'));
            if (null === $type) {
                $problems[] = new FeedbackProblem($field, 'feedbackElementTypeError');
                continue;
            }

            // Named twice, or of another type now: a new element, not the stored one rewritten.
            $source = $stored[$row->int('id') ?? 0] ?? null;
            if (null !== $source && $source->getType() !== $type) {
                $source = null;
            }
            unset($stored[$row->int('id') ?? 0]);

            $options = $type->hasOptions() ? $this->options($row->objects('options'), $source?->getSettings()->optionIds() ?? []) : [];
            $drafts[] = [
                'source' => $source,
                'type' => $type,
                'question' => $this->question($row, $field, $problems),
                'required' => $row->bool('required'),
                'settings' => $this->settings($type, $row, $options, $field, $problems),
            ];
        }

        return $drafts;
    }

    /**
     * Once somebody has answered: the stored elements in their stored order, with the wording posted
     * for each. A row that names nothing stored is ignored - the page was opened before the answer.
     *
     * @param list<JsonRequestPayload> $rows
     * @param list<FeedbackProblem>    $problems
     *
     * @return list<ElementDraft>
     */
    private function rewordedElements(Feedback $feedback, array $rows, array &$problems): array
    {
        $posted = [];
        foreach ($rows as $row) {
            $posted[$row->int('id') ?? 0] = $row;
        }

        $drafts = [];
        foreach ($feedback->getElements() as $index => $element) {
            $row = $posted[(int) $element->getId()] ?? null;
            $settings = $element->getSettings();
            $question = $element->getQuestion();
            if (null !== $row) {
                $field = 'elements.'.$index;
                $labels = [];
                foreach ($row->objects('options') as $option) {
                    $labels[$option->string('id')] = $this->line($option->string('label'));
                }
                $options = array_map(static fn (array $option): array => ['id' => $option['id'], 'label' => $labels[$option['id']] ?? $option['label']], $settings->options);
                $question = $this->question($row, $field, $problems);
                $settings = $this->settings($element->getType(), $row, $options, $field, $problems, $settings);
            }

            $drafts[] = ['source' => $element, 'type' => $element->getType(), 'question' => $question, 'required' => $element->isRequired(), 'settings' => $settings];
        }

        return $drafts;
    }

    /** @param list<FeedbackProblem> $problems */
    private function question(JsonRequestPayload $row, string $field, array &$problems): string
    {
        $question = $this->line($row->string('question'));
        if ('' === $question) {
            $problems[] = new FeedbackProblem($field, 'feedbackQuestionRequiredError');
        } elseif (mb_strlen($question) > self::QUESTION_LENGTH) {
            $problems[] = new FeedbackProblem($field, 'feedbackTooLongError', ['%limit%' => self::QUESTION_LENGTH]);
        }

        return $question;
    }

    /**
     * @param list<FeedbackOption>         $options
     * @param list<FeedbackProblem>        $problems
     * @param FeedbackElementSettings|null $frozen   keeps its counts, whatever was posted
     */
    private function settings(FeedbackElementType $type, JsonRequestPayload $row, array $options, string $field, array &$problems, ?FeedbackElementSettings $frozen = null): FeedbackElementSettings
    {
        $low = $this->line($row->string('low'));
        $high = $this->line($row->string('high'));
        $words = array_map($this->line(...), $row->strings('words'));
        $top = null !== $frozen ? $frozen->top : $row->int('top', 3);
        $max = null !== $frozen ? $frozen->max : ($row->int('max') ?: null);

        $tooLong = static fn (string $label, int $limit): bool => mb_strlen($label) > $limit;
        if (FeedbackElementType::Stars === $type && (5 !== \count($words) || \in_array('', $words, true))) {
            $problems[] = new FeedbackProblem($field, 'feedbackStarWordsError');
        }
        if (array_any([$low, $high, ...$words], static fn (string $label): bool => $tooLong($label, self::LABEL_LENGTH))) {
            $problems[] = new FeedbackProblem($field, 'feedbackLabelTooLongError', ['%limit%' => self::LABEL_LENGTH]);
        }

        if ($type->hasOptions()) {
            $labels = array_column($options, 'label');
            $least = FeedbackElementType::Top === $type ? (int) $top + 1 : 2;
            if (\in_array('', $labels, true)) {
                $problems[] = new FeedbackProblem($field, 'feedbackEmptyOptionError');
            } elseif (FeedbackElementType::Top === $type && ($top < 2 || $top > 5)) {
                $problems[] = new FeedbackProblem($field, 'feedbackTopError');
            } elseif (\count($labels) < $least || \count($labels) > $type->maxOptions()) {
                $problems[] = new FeedbackProblem($field, 'feedbackOptionCountError', ['%min%' => $least, '%max%' => $type->maxOptions()]);
            } elseif (\count(array_unique(array_map(mb_strtolower(...), $labels))) !== \count($labels)) {
                $problems[] = new FeedbackProblem($field, 'feedbackSameOptionError');
            } elseif (array_any($labels, static fn (string $label): bool => $tooLong($label, self::OPTION_LENGTH))) {
                $problems[] = new FeedbackProblem($field, 'feedbackLabelTooLongError', ['%limit%' => self::OPTION_LENGTH]);
            } elseif (FeedbackElementType::Multi === $type && null !== $max && ($max < 2 || $max > \count($labels))) {
                $problems[] = new FeedbackProblem($field, 'feedbackMaxError');
            }
        }

        return FeedbackElementSettings::fromArray(['low' => $low, 'high' => $high, 'words' => $words, 'options' => $options, 'max' => $max, 'top' => $top]);
    }

    /**
     * An option already stored keeps its id; any other gets a new one, random - never its rank. A
     * questionnaire opened before the change then names an option that no longer exists and is
     * refused, rather than being counted for whatever took its place.
     *
     * @param list<JsonRequestPayload> $rows
     * @param list<string>             $known
     *
     * @return list<FeedbackOption>
     */
    private function options(array $rows, array $known): array
    {
        $options = [];
        foreach ($rows as $row) {
            $id = $row->string('id');
            if (!\in_array($id, $known, true) || \in_array($id, array_column($options, 'id'), true)) {
                $id = bin2hex(random_bytes(4));
            }
            $options[] = ['id' => $id, 'label' => $this->line($row->string('label'))];
        }

        return $options;
    }

    /** @param list<Program> $programs */
    private function program(?int $id, array $programs, ?Program $current): ?Program
    {
        foreach ([...$programs, ...(null !== $current ? [$current] : [])] as $program) {
            if (null !== $id && $program->getId() === $id) {
                return $program;
            }
        }

        return null;
    }

    private function moment(string $value): ?\DateTimeImmutable
    {
        $moment = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', substr($value, 0, 16));

        return false !== $moment ? $moment : null;
    }

    private function minute(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        return $moment->setTime((int) $moment->format('H'), (int) $moment->format('i'));
    }

    private function line(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    private function paragraphs(string $value): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $value));
    }

    private function touch(Feedback $feedback, User $by): void
    {
        $feedback->setLastUpdatedBy($by);
        $feedback->setLastUpdatedDate(new \DateTimeImmutable());
    }
}
