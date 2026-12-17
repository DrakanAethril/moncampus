<?php

declare(strict_types=1);

namespace App\Tests\Service\Wall;

use App\Service\Wall\WallLabelInk;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WallLabelInkTest extends TestCase
{
    #[DataProvider('colors')]
    public function testTheInkFollowsTheColor(string $color, string $ink): void
    {
        self::assertSame($ink, WallLabelInk::on($color));
    }

    /** @return iterable<string, array{string, string}> */
    public static function colors(): iterable
    {
        yield 'white' => ['#ffffff', WallLabelInk::DARK];
        yield 'yellow' => ['#ffe600', WallLabelInk::DARK];
        yield 'pastel' => ['#dbe7f2', WallLabelInk::DARK];
        yield 'black' => ['#000000', WallLabelInk::LIGHT];
        yield 'navy' => ['#12344d', WallLabelInk::LIGHT];
        yield 'dark red' => ['#a01818', WallLabelInk::LIGHT];
    }

    public function testEveryColorLeavesAReadableLabel(): void
    {
        for ($red = 0; $red <= 255; $red += 15) {
            for ($green = 0; $green <= 255; $green += 15) {
                for ($blue = 0; $blue <= 255; $blue += 15) {
                    $color = \sprintf('#%02x%02x%02x', $red, $green, $blue);
                    self::assertGreaterThanOrEqual(4.5, WallLabelInk::contrast($color, WallLabelInk::on($color)), $color);
                }
            }
        }
    }
}
