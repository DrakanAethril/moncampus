<?php

declare(strict_types=1);

namespace App\Service\AnswerCard;

/**
 * The forty paper cards: what is printed on each, and the only place that says so - the PDF, the
 * demonstration on screen and the reader in the browser are all given this deck.
 *
 * **A printed card is for ever.** Teachers keep and laminate them: a pattern or an order of letters
 * changed here makes every set already printed read wrong. Never edit a line; a better deck would be
 * a second one, under other patterns.
 *
 * A pattern is a black ring one module thick around 5 x 5 modules (25 bits, row by row from the top
 * left, 1 is black). Any two, turned any way, differ by at least eight bits, and no card looks like
 * itself turned: that is what lets the reader forgive two misread modules and still never mistake a
 * card or a letter (tests/js/answer-card-reader-bench.js, AnswerCardDeckTest).
 *
 * The letters are written clockwise from the top side. Two neighbouring numbers never carry a letter
 * on the same side, nor in the same turning order: how a neighbour holds theirs says nothing.
 */
final class AnswerCardDeck
{
    public const int SIZE = 40;

    /** The modules of a side, the black ring included. */
    public const int MODULES = 7;

    public const string LETTERS = 'ABCD';

    private const array PATTERNS = [
        14448708, 21601628, 32550693, 23524432, 11233712, 10165495, 14609933, 23329587, 27838982, 30249737,
        31658, 7995943, 3534659, 14131915, 24212595, 10957596, 20149238, 22141792, 774587, 11289187,
        3066969, 19058091, 1024472, 31985424, 29821007, 11136122, 5693414, 7100719, 1538684, 33087201,
        15812293, 17976919, 8333339, 9546777, 26608915, 31494852, 7054002, 22399163, 32497940, 29573476,
    ];

    private const array SIDES = [
        'BADC', 'CDAB', 'DBCA', 'BADC', 'CDAB', 'DBCA', 'ACBD', 'BDCA', 'DABC', 'ACDB',
        'BDAC', 'CABD', 'DBAC', 'ACBD', 'BDCA', 'DABC', 'ACDB', 'BDAC', 'CADB', 'DBAC',
        'ADCB', 'CABD', 'DBAC', 'ACBD', 'BADC', 'CDAB', 'DBCA', 'BADC', 'CDAB', 'DBCA',
        'ACBD', 'BDCA', 'DABC', 'ACDB', 'BDAC', 'CABD', 'DBAC', 'ACBD', 'BDCA', 'DABC',
    ];

    public static function has(int $number): bool
    {
        return $number >= 1 && $number <= self::SIZE;
    }

    /** @return list<int> card 1 first: what the browser's reader compares a picture with */
    public static function patterns(): array
    {
        return self::PATTERNS;
    }

    /** @return list<string> card 1 first, each the four letters clockwise from the top */
    public static function sides(): array
    {
        return self::SIDES;
    }

    /** The letter that is up when the given side is: 0 the top, 1 the right, 2 the bottom, 3 the left. */
    public static function letterAt(int $number, int $side): string
    {
        return self::SIDES[$number - 1][$side];
    }

    /**
     * The black modules of a card, ring included, as [column, row] from the top left - drawn by the
     * PDF and by the screen alike.
     *
     * @return list<array{int, int}>
     */
    public static function blackModules(int $number): array
    {
        $last = self::MODULES - 1;
        $modules = [];
        for ($row = 0; $row <= $last; ++$row) {
            for ($column = 0; $column <= $last; ++$column) {
                $ring = 0 === $row || 0 === $column || $last === $row || $last === $column;
                if ($ring || 1 === (self::PATTERNS[$number - 1] >> (($row - 1) * 5 + $column - 1) & 1)) {
                    $modules[] = [$column, $row];
                }
            }
        }

        return $modules;
    }
}
