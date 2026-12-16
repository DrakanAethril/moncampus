<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\FeedbackTheme;
use PHPUnit\Framework\TestCase;

/**
 * Each theme of a feedback is drawn by assets/styles/feedback/respond.css, with the background the enum
 * announces to the browser's bar - and stays readable: WCAG AA for the ink on the background, on the
 * level that rises under it, on the cards over both, and for the button.
 */
class FeedbackThemeStylesheetTest extends TestCase
{
    public function testEveryThemeIsDrawnAndReadable(): void
    {
        $css = (string) file_get_contents(\dirname(__DIR__, 2).'/assets/styles/feedback/respond.css');
        preg_match_all('/\[data-feedback-theme="(\w+)"\] \{([^}]+)\}/', $css, $blocks, \PREG_SET_ORDER);
        self::assertEqualsCanonicalizing(array_column(FeedbackTheme::cases(), 'value'), array_column($blocks, 1));

        foreach ($blocks as [, $name, $body]) {
            preg_match_all('/--cm-fb-([\w-]+): (#[0-9a-f]+)/', $body, $properties);
            $colors = array_combine($properties[1], $properties[2]);
            self::assertSame(FeedbackTheme::from($name)->background(), $colors['back']);

            // A seasonal theme, and only it, has drawings: its words are read over the motif too.
            $isSeasonal = null !== FeedbackTheme::from($name)->season();
            self::assertSame($isSeasonal, isset($colors['motif']), $name);
            foreach ($isSeasonal ? ['scenery', 'pattern'] : [] as $drawing) {
                self::assertStringContainsString("url(\"../../images/feedback/$name-$drawing.svg\")", $body);
                self::assertFileExists(\dirname(__DIR__, 2)."/assets/images/feedback/$name-$drawing.svg");
            }

            foreach (['back', 'fill', ...($isSeasonal ? ['motif'] : [])] as $ground) {
                self::assertContrast(4.5, $colors['ink'], $colors[$ground], $name.': ink on '.$ground);
                self::assertContrast(4.5, $colors['ink'], self::over($colors['card'], $colors[$ground]), $name.': ink on a card over '.$ground);
                // What tells a ticked option apart is a shape, not a text: 3 is its threshold.
                self::assertContrast(3, $colors['accent'], $colors[$ground], $name.': accent on '.$ground);
            }
            self::assertContrast(4.5, $colors['on-accent'], $colors['accent'], $name.': the button');
        }
    }

    public function testTheSeasonComesFirstInThePicker(): void
    {
        $groups = static fn (string $day): array => array_map(static fn (array $themes): array => array_column($themes, 'value'), FeedbackTheme::groupsOn(new \DateTimeImmutable($day)));

        self::assertSame(['feedbackThemesInSeasonLabel', 'feedbackThemesAllYearLabel', 'feedbackThemesOtherSeasonsLabel'], array_keys($groups('2026-12-16')));
        foreach (['2026-10-31' => ['automne', 'halloween'], '2026-11-24' => ['automne'], '2026-11-30' => ['automne', 'noel'], '2026-12-31' => ['noel'], '2027-01-06' => ['noel'], '2027-01-07' => ['neige'], '2027-03-16' => ['cerisier'], '2027-08-31' => ['ete']] as $day => $expected) {
            self::assertSame($expected, $groups($day)['feedbackThemesInSeasonLabel'], $day);
        }
        // Nothing between two seasons: the group is not drawn empty.
        self::assertArrayNotHasKey('feedbackThemesInSeasonLabel', $groups('2027-09-10'));
        self::assertCount(\count(FeedbackTheme::cases()), array_merge(...array_values($groups('2026-12-16'))));
    }

    private static function assertContrast(float $least, string $a, string $b, string $what): void
    {
        $light = max(self::luminance($a), self::luminance($b));
        $dark = min(self::luminance($a), self::luminance($b));
        $ratio = ($light + 0.05) / ($dark + 0.05);

        self::assertGreaterThanOrEqual($least, $ratio, \sprintf('%s: %.2f', $what, $ratio));
    }

    /** An eight-digit colour laid over an opaque one. */
    private static function over(string $top, string $ground): string
    {
        [$red, $green, $blue, $alpha] = [...self::channels($top), hexdec(substr($top, 7, 2)) / 255];
        $under = self::channels($ground);

        return \sprintf('#%02x%02x%02x', ...array_map(static fn (float|int $over, int $base): int => (int) round($over * $alpha + $base * (1 - $alpha)), [$red, $green, $blue], $under));
    }

    private static function luminance(string $color): float
    {
        [$red, $green, $blue] = array_map(static function (int $channel): float {
            $value = $channel / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, self::channels($color));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }

    /** @return array{int, int, int} */
    private static function channels(string $color): array
    {
        return [(int) hexdec(substr($color, 1, 2)), (int) hexdec(substr($color, 3, 2)), (int) hexdec(substr($color, 5, 2))];
    }
}
