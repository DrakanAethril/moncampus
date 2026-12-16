<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What the respondent's screens, the projected one and the poster wear. The colours themselves are
 * six custom properties per theme in assets/styles/feedback/respond.css, under
 * `[data-feedback-theme]`: adding a theme is a case here and a block there
 * (tests/Service/Feedback/FeedbackThemeStylesheetTest.php checks the pairing and the contrasts).
 */
enum FeedbackTheme: string
{
    case Horizon = 'horizon';
    case Corail = 'corail';
    case Prairie = 'prairie';
    case Lagon = 'lagon';
    case Prune = 'prune';

    public function labelKey(): string
    {
        return match ($this) {
            self::Horizon => 'feedbackThemeHorizonLabel',
            self::Corail => 'feedbackThemeCorailLabel',
            self::Prairie => 'feedbackThemePrairieLabel',
            self::Lagon => 'feedbackThemeLagonLabel',
            self::Prune => 'feedbackThemePruneLabel',
        };
    }

    /** The background, for what cannot read the stylesheet: the browser's bar on a phone, the PDF poster. */
    public function background(): string
    {
        return match ($this) {
            self::Horizon => '#1b6ba8',
            self::Corail => '#fbdfd2',
            self::Prairie => '#e0f0d8',
            self::Lagon => '#d3f0f0',
            self::Prune => '#57286b',
        };
    }
}
