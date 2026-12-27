<?php

declare(strict_types=1);

namespace App\Tests\Service\AnswerCard;

use App\Service\AnswerCard\AnswerCardDeck;
use PHPUnit\Framework\TestCase;

/** The printed deck: what the reader's tolerance rests on, and what must never move once on paper. */
class AnswerCardDeckTest extends TestCase
{
    public function testAnyTwoCardsDifferByEightModulesHoweverTheyAreTurned(): void
    {
        $patterns = AnswerCardDeck::patterns();
        self::assertCount(AnswerCardDeck::SIZE, $patterns);

        foreach ($patterns as $index => $pattern) {
            $turned = $pattern;
            for ($turn = 1; $turn <= 3; ++$turn) {
                $turned = self::turn($turned);
                self::assertGreaterThanOrEqual(8, self::distance($pattern, $turned), 'card '.($index + 1).' looks like itself turned');
            }
            foreach (\array_slice($patterns, $index + 1, null, true) as $other => $second) {
                for ($turn = 0; $turn < 4; ++$turn) {
                    self::assertGreaterThanOrEqual(8, self::distance($pattern, $second), \sprintf('cards %d and %d', $index + 1, $other + 1));
                    $second = self::turn($second);
                }
            }
        }
    }

    public function testNeighboursNeverCarryALetterOnTheSameSide(): void
    {
        $sides = AnswerCardDeck::sides();
        self::assertCount(AnswerCardDeck::SIZE, $sides);

        foreach ($sides as $index => $letters) {
            self::assertSame(['A', 'B', 'C', 'D'], array_values(array_unique(self::sorted($letters))));
            for ($side = 0; isset($sides[$index + 1]) && $side < 4; ++$side) {
                self::assertNotSame($letters[$side], $sides[$index + 1][$side], \sprintf('cards %d and %d, side %d', $index + 1, $index + 2, $side));
            }
        }
    }

    /** Sets are printed and laminated: this fails the day somebody edits one. */
    public function testThePrintedDeckNeverChanges(): void
    {
        self::assertSame('6cb34ffe', hash('crc32b', implode(',', AnswerCardDeck::patterns()).'|'.implode(',', AnswerCardDeck::sides())));
    }

    public function testACardIsARingAroundItsPattern(): void
    {
        $modules = AnswerCardDeck::blackModules(1);

        self::assertCount(24 + substr_count(decbin(AnswerCardDeck::patterns()[0]), '1'), $modules);
        self::assertContains([0, 0], $modules);
        self::assertContains([6, 6], $modules);
        self::assertSame('B', AnswerCardDeck::letterAt(1, 0));
        self::assertTrue(AnswerCardDeck::has(40));
        self::assertFalse(AnswerCardDeck::has(41));
        self::assertFalse(AnswerCardDeck::has(0));
    }

    /** @return list<string> */
    private static function sorted(string $letters): array
    {
        $list = str_split($letters);
        sort($list);

        return $list;
    }

    private static function turn(int $pattern): int
    {
        $turned = 0;
        for ($row = 0; $row < 5; ++$row) {
            for ($column = 0; $column < 5; ++$column) {
                $turned |= ($pattern >> ($row * 5 + $column) & 1) << ($column * 5 + 4 - $row);
            }
        }

        return $turned;
    }

    private static function distance(int $one, int $other): int
    {
        return substr_count(decbin($one ^ $other), '1');
    }
}
