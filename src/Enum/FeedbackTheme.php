<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What the respondent's screens, the projected one and the poster wear. The colours themselves are
 * six custom properties per theme - and a motif and a scenery for a seasonal one - in assets/styles/feedback/respond.css, under
 * `[data-feedback-theme]`: adding a theme is a case here and a block there
 * (tests/Enum/FeedbackThemeStylesheetTest.php checks the pairing and the contrasts).
 */
enum FeedbackTheme: string
{
    case Horizon = 'horizon';
    case Corail = 'corail';
    case Prairie = 'prairie';
    case Lagon = 'lagon';
    case Prune = 'prune';
    case Automne = 'automne';
    case Halloween = 'halloween';
    case Noel = 'noel';
    case Neige = 'neige';
    case Cerisier = 'cerisier';
    case Ete = 'ete';

    public function labelKey(): string
    {
        return match ($this) {
            self::Horizon => 'feedbackThemeHorizonLabel',
            self::Corail => 'feedbackThemeCorailLabel',
            self::Prairie => 'feedbackThemePrairieLabel',
            self::Lagon => 'feedbackThemeLagonLabel',
            self::Prune => 'feedbackThemePruneLabel',
            self::Automne => 'feedbackThemeAutomneLabel',
            self::Halloween => 'feedbackThemeHalloweenLabel',
            self::Noel => 'feedbackThemeNoelLabel',
            self::Neige => 'feedbackThemeNeigeLabel',
            self::Cerisier => 'feedbackThemeCerisierLabel',
            self::Ete => 'feedbackThemeEteLabel',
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
            self::Automne => '#fbe3b5',
            self::Halloween => '#1c1330',
            self::Noel => '#a51e2b',
            self::Neige => '#dde6f6',
            self::Cerisier => '#fde3ec',
            self::Ete => '#ffe59a',
        };
    }

    /**
     * When a seasonal theme is put forward, month-day, both ends included; null for one of any season.
     * It is only an order in the picker: every theme is chosen all year, and none applies itself.
     *
     * @return array{string, string}|null
     */
    public function season(): ?array
    {
        return match ($this) {
            self::Automne => ['09-22', '11-30'],
            self::Halloween => ['10-15', '11-02'],
            self::Noel => ['11-25', '01-06'],
            self::Neige => ['01-07', '03-15'],
            self::Cerisier => ['03-16', '05-31'],
            self::Ete => ['06-01', '08-31'],
            default => null,
        };
    }

    public function isInSeasonOn(\DateTimeInterface $day): bool
    {
        if (null === $season = $this->season()) {
            return false;
        }
        [$from, $to] = $season;
        $date = $day->format('m-d');

        // Christmas runs over the new year.
        return $from <= $to ? $date >= $from && $date <= $to : $date >= $from || $date <= $to;
    }

    /**
     * The picker's groups on that day, by label key: the season's first, then those of any season, then
     * the other seasons'.
     *
     * @return array<string, list<self>>
     */
    public static function groupsOn(\DateTimeInterface $day): array
    {
        $groups = ['feedbackThemesInSeasonLabel' => [], 'feedbackThemesAllYearLabel' => [], 'feedbackThemesOtherSeasonsLabel' => []];
        foreach (self::cases() as $theme) {
            $groups[match (true) {
                null === $theme->season() => 'feedbackThemesAllYearLabel',
                $theme->isInSeasonOn($day) => 'feedbackThemesInSeasonLabel',
                default => 'feedbackThemesOtherSeasonsLabel',
            }][] = $theme;
        }

        return array_filter($groups);
    }
}
