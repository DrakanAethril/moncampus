<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use App\Entity\Feedback;
use App\Entity\FeedbackElement;
use App\Enum\FeedbackElementType;
use App\Enum\FeedbackTheme;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A feedback as the browser reads it, in two shapes: the editor's document, which FeedbackWriter reads
 * back, and the questionnaire the respondent's page plays - which carries the public title and never
 * the name the feedback has in Formatool.
 *
 * @phpstan-import-type FeedbackOption from FeedbackElementSettings
 *
 * @phpstan-type ElementRow array{id: int|null, type: string, question: string, required: bool, low: string, high: string, words: list<string>, options: list<FeedbackOption>, max: int|null, top: int|null}
 * @phpstan-type EditorDocument array{name: string, publicTitle: string, welcomeEnabled: bool, welcomeText: string, thanks: string, theme: string, program: int|null, audience: string, opensAt: string, closesAt: string, elements: list<ElementRow>}
 */
final class FeedbackDocument
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    /** @return EditorDocument */
    public function forEditor(Feedback $feedback): array
    {
        return [
            'name' => $feedback->getName(),
            'publicTitle' => (string) $feedback->getPublicTitle(),
            'welcomeEnabled' => $feedback->isWelcomeEnabled(),
            'welcomeText' => (string) $feedback->getWelcomeText(),
            'thanks' => $feedback->getThanks(),
            'theme' => $feedback->getTheme()->value,
            'program' => $feedback->getProgram()?->getId(),
            'audience' => $feedback->getAudience()->value,
            'opensAt' => $feedback->getOpensAt()->format('Y-m-d\TH:i'),
            'closesAt' => $feedback->getClosesAt()->format('Y-m-d\TH:i'),
            'elements' => array_map($this->element(...), $feedback->getElements()),
        ];
    }

    /**
     * What the document is now, in one word: the editor opens on it and sends it back, and another one
     * by then means somebody has saved in between. An answer does not move it.
     */
    public function version(Feedback $feedback): string
    {
        return hash('xxh128', json_encode($this->forEditor($feedback), \JSON_THROW_ON_ERROR));
    }

    /**
     * « Dupliquer »: the same questionnaire and the same theme, as a new one nobody has saved yet -
     * without dates, without an id anywhere, and so without a single answer.
     *
     * @return EditorDocument
     */
    public function forCopy(Feedback $feedback, string $name): array
    {
        $elements = array_map(function (FeedbackElement $element): array {
            $row = $this->element($element);
            $row['id'] = null;
            $row['options'] = array_map(static fn (array $option): array => ['id' => '', 'label' => $option['label']], $row['options']);

            return $row;
        }, $feedback->getElements());

        return ['name' => $name, 'opensAt' => '', 'closesAt' => '', 'elements' => $elements] + $this->forEditor($feedback);
    }

    /** @return EditorDocument the page « Nouveau feedback » opens on: from now, for a day, with nothing to ask yet */
    public function blank(\DateTimeImmutable $now): array
    {
        return [
            'name' => '',
            'publicTitle' => '',
            'welcomeEnabled' => true,
            'welcomeText' => '',
            'thanks' => $this->translator->trans('feedbackThanksDefault'),
            'theme' => FeedbackTheme::Horizon->value,
            'program' => null,
            'audience' => 'everyone',
            'opensAt' => $now->format('Y-m-d\TH:i'),
            'closesAt' => $now->modify('+1 day')->format('Y-m-d\TH:i'),
            'elements' => [],
        ];
    }

    /** @return array{title: string, welcomeEnabled: bool, welcomeText: string, elements: list<ElementRow>} */
    public function forRespondent(Feedback $feedback): array
    {
        return [
            'title' => $feedback->displayTitle(),
            'welcomeEnabled' => $feedback->isWelcomeEnabled(),
            'welcomeText' => (string) $feedback->getWelcomeText(),
            'elements' => array_map($this->element(...), $feedback->getElements()),
        ];
    }

    /** @return ElementRow */
    private function element(FeedbackElement $element): array
    {
        $settings = $element->getSettings();

        return [
            'id' => $element->getId(),
            'type' => $element->getType()->value,
            'question' => $element->getQuestion(),
            'required' => $element->isRequired(),
            'low' => $settings->low,
            'high' => $settings->high,
            'words' => $settings->words,
            'options' => $settings->options,
            'max' => $settings->max,
            'top' => FeedbackElementType::Top === $element->getType() ? $settings->top : null,
        ];
    }
}
