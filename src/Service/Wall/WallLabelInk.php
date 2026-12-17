<?php

declare(strict_types=1);

namespace App\Service\Wall;

/**
 * The ink of a label whose colour was picked freely: black or white, whichever reads better on it.
 * One of the two always reaches 4.5:1, WCAG's AA threshold for a text this small - which no softer
 * pair of inks can promise for every colour.
 */
final class WallLabelInk
{
    public const string DARK = '#000000';
    public const string LIGHT = '#ffffff';

    /** @param string $color `#rrggbb`, as WallWriter::color() lets it through */
    public static function on(string $color): string
    {
        return self::contrast($color, self::DARK) >= self::contrast($color, self::LIGHT) ? self::DARK : self::LIGHT;
    }

    public static function contrast(string $one, string $other): float
    {
        $luminances = [self::luminance($one), self::luminance($other)];

        return (max($luminances) + 0.05) / (min($luminances) + 0.05);
    }

    private static function luminance(string $color): float
    {
        [$red, $green, $blue] = array_map(static function (string $channel): float {
            $value = hexdec($channel) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($color, 1), 2));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }
}
