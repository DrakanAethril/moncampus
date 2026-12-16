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

            foreach (['back', 'fill'] as $ground) {
                self::assertContrast(4.5, $colors['ink'], $colors[$ground], $name.': ink on '.$ground);
                self::assertContrast(4.5, $colors['ink'], self::over($colors['card'], $colors[$ground]), $name.': ink on a card over '.$ground);
                // What tells a ticked option apart is a shape, not a text: 3 is its threshold.
                self::assertContrast(3, $colors['accent'], $colors[$ground], $name.': accent on '.$ground);
            }
            self::assertContrast(4.5, $colors['on-accent'], $colors['accent'], $name.': the button');
        }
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
