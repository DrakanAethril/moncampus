<?php

declare(strict_types=1);

namespace App\Tests\Service\Feedback;

use App\Service\Feedback\QrCodePng;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use PHPUnit\Framework\TestCase;

class QrCodePngTest extends TestCase
{
    public function testTheFileHoldsTheCodeAndItsQuietZone(): void
    {
        $matrix = (new Builder(writer: new SvgWriter(), data: 'https://example.org/feedback/ABC234'))->build()->getMatrix();
        $png = QrCodePng::of($matrix, 300);

        $size = getimagesizefromstring($png);
        self::assertIsArray($size);
        self::assertSame('image/png', $size['mime']);
        $modules = $matrix->getBlockCount() + 8;
        $scale = intdiv(300, $modules);
        self::assertSame([$modules * $scale, $modules * $scale], [$size[0], $size[1]]);

        // The pixels read back, one per module.
        $length = unpack('N', substr($png, 33, 4))[1] ?? 0;
        $lines = str_split((string) gzuncompress(substr($png, 41, $length)), 1 + (int) ceil($modules * $scale / 8));
        self::assertCount($modules * $scale, $lines);
        for ($row = 0; $row < $matrix->getBlockCount(); ++$row) {
            for ($column = 0; $column < $matrix->getBlockCount(); ++$column) {
                $x = ($column + 4) * $scale;
                $bit = \ord($lines[($row + 4) * $scale][1 + intdiv($x, 8)]) >> (7 - $x % 8) & 1;
                self::assertSame($matrix->getBlockValue($row, $column), 1 - $bit);
            }
        }
        self::assertSame("\xff", $lines[0][1], 'the quiet zone is white');
    }
}
