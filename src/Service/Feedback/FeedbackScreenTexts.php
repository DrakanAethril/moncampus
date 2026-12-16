<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The words of the respondent's screens, handed whole to assets/feedback/questionnaire.js by the
 * public page and by the editor's preview. A `%count%` stays in them: the browser fills it.
 */
final readonly class FeedbackScreenTexts
{
    private const array KEYS = [
        'logoAlt' => 'feedbackScreenLogoAlt',
        'start' => 'feedbackScreenStartAction',
        'next' => 'feedbackScreenNextAction',
        'skip' => 'feedbackScreenSkipAction',
        'send' => 'feedbackScreenSendAction',
        'sending' => 'feedbackScreenSendingLabel',
        'back' => 'feedbackScreenBackAction',
        'questionOf' => 'feedbackScreenQuestionOfLabel',
        'emptyQuestion' => 'feedbackScreenEmptyQuestion',
        'optional' => 'feedbackScreenOptionalHint',
        'questions' => 'feedbackScreenQuestionsFact',
        'oneQuestion' => 'feedbackScreenOneQuestionFact',
        'minutes' => 'feedbackScreenMinutesFact',
        'oneMinute' => 'feedbackScreenOneMinuteFact',
        'anonymous' => 'feedbackScreenAnonymousFact',
        'anonymousReserved' => 'feedbackScreenAnonymousReservedFact',
        'keyHint' => 'feedbackScreenKeyHint',
        'starOf' => 'feedbackScreenStarOfLabel',
        'rank' => 'feedbackScreenRankLabel',
        'noName' => 'feedbackScreenNoNameHint',
        'placeholder' => 'feedbackScreenTextPlaceholder',
        'multi' => 'feedbackScreenMultiHint',
        'multiMax' => 'feedbackScreenMultiMaxHint',
        'top' => 'feedbackScreenTopHint',
        'thanksTitle' => 'feedbackScreenThanksTitle',
        'thanksText' => 'feedbackScreenThanksText',
        'offlineTitle' => 'feedbackScreenOfflineTitle',
        'offlineText' => 'feedbackScreenOfflineText',
        'resend' => 'feedbackScreenResendAction',
        'tooManyText' => 'feedbackScreenTooManyText',
        'changedTitle' => 'feedbackScreenChangedTitle',
        'changedText' => 'feedbackScreenChangedText',
        'restart' => 'feedbackScreenRestartAction',
        'nothingTitle' => 'feedbackScreenNothingTitle',
        'nothingText' => 'feedbackScreenNothingText',
    ];

    public function __construct(private TranslatorInterface $translator)
    {
    }

    /** @return array<string, string> */
    public function all(): array
    {
        return array_map(fn (string $key): string => $this->translator->trans($key), self::KEYS);
    }
}
