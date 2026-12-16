<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use Endroid\QrCode\Matrix\MatrixInterface;

/**
 * A QR code as a PNG file, written by hand: the library's own PNG writer asks for the GD extension,
 * which this image does not carry and which nothing else here would use. Black squares on white are
 * the simplest PNG there is - one bit a pixel, no palette, no transparency.
 */
final class QrCodePng
{
    /** Pixels are whole: the file is the widest multiple of the code that fits in `$size`. */
    public static function of(MatrixInterface $matrix, int $size, int $quietModules = 4): string
    {
        $modules = $matrix->getBlockCount() + 2 * $quietModules;
        $scale = max(1, intdiv($size, $modules));
        $width = $modules * $scale;

        $pixels = '';
        for ($row = -$quietModules; $row < $matrix->getBlockCount() + $quietModules; ++$row) {
            $bits = '';
            for ($column = -$quietModules; $column < $matrix->getBlockCount() + $quietModules; ++$column) {
                $bits .= str_repeat(self::isDark($matrix, $row, $column) ? '0' : '1', $scale);
            }
            // Each line opens on its filter, 0 being « none », and ends on a whole byte.
            $line = "\0".implode('', array_map(static fn (string $byte): string => \chr((int) bindec(str_pad($byte, 8, '1'))), str_split($bits, 8)));
            $pixels .= str_repeat($line, $scale);
        }

        return "\x89PNG\r\n\x1a\n"
            .self::chunk('IHDR', pack('NNC5', $width, $width, 1, 0, 0, 0, 0))
            .self::chunk('IDAT', (string) gzcompress($pixels, 9))
            .self::chunk('IEND', '');
    }

    private static function isDark(MatrixInterface $matrix, int $row, int $column): bool
    {
        $last = $matrix->getBlockCount() - 1;

        return min($row, $column) >= 0 && max($row, $column) <= $last && 1 === $matrix->getBlockValue($row, $column);
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', \strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }
}
