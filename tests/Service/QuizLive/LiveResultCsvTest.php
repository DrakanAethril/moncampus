<?php

declare(strict_types=1);

namespace App\Tests\Service\QuizLive;

use App\Service\QuizLive\LiveResultCsv;
use PHPUnit\Framework\TestCase;

/**
 * The CSV of a live contest's results, on the sheet alone. Reading it off a real contest is
 * App\Tests\Functional\QuizLivePublicTest.
 */
class LiveResultCsvTest extends TestCase
{
    public function testEachPlayerHasAColumnPerQuestionTheirRightAnswersAndAMarkOutOf20(): void
    {
        $lines = LiveResultCsv::lines($this->sheet(), 'BTS SIO 1');

        self::assertSame(['Rang', 'Participant', 'Statut', 'Q1', 'Q2', 'Q4', 'Bonnes réponses (sur 3)', 'Note sur 20'], $lines[0], 'the vote (3) has no column, the others keep their number');
        self::assertSame(['1', 'Alice Martin', 'Classe', '1', '1', '1', '3', '20,00'], $lines[1]);
        self::assertSame(['2', 'Bruno Petit', 'Classe', '1', '0', '0', '1', '6,67'], $lines[2], 'a silence is a 0');
        self::assertSame(['3', "'=Zorro", 'Invité', '', '0', '1', '1', '6,67'], $lines[3], 'a question joined too late is empty; a nickname is never a formula');
        self::assertSame(['4', 'Chloé Durand', 'Autre compte', '0', '1', '0', '1', '6,67'], $lines[4]);
    }

    public function testTheClassThenEverybodyHaveEachQuestionsRateTheContestsRateAndTheMeanMark(): void
    {
        $lines = LiveResultCsv::lines($this->sheet(), 'BTS SIO 1');

        self::assertSame([], $lines[5]);
        self::assertSame(['', 'Taux de réussite - classe BTS SIO 1', '', '100 %', '50 %', '50 %', '67 %', '13,33'], $lines[6]);
        self::assertSame(['', 'Taux de réussite - tous les participants', '', '67 %', '50 %', '50 %', '50 %', '10,00'], $lines[7], 'Q1 out of the three players who saw it');
        self::assertCount(8, $lines);
    }

    public function testAContestOfNoClassHasNoClassLine(): void
    {
        $lines = LiveResultCsv::lines($this->sheet(), null);

        self::assertSame('Compte', $lines[4][2]);
        self::assertSame('Taux de réussite - tous les participants', $lines[6][1]);
        self::assertCount(7, $lines);
    }

    public function testNobodyGivesEmptyFigures(): void
    {
        $lines = LiveResultCsv::lines(['rows' => [], 'scored' => 1, 'graded' => [true]], 'BTS');

        self::assertSame(['', 'Taux de réussite - classe BTS', '', '', '', ''], $lines[2]);
    }

    /**
     * Four questions, the third a vote; Zorro joined after the first.
     *
     * @return array{rows: list<array{rank: int, name: string, status: 'class'|'account'|'guest', marks: list<string>, seen: list<bool>, right: int}>, scored: int, graded: list<bool>}
     */
    private function sheet(): array
    {
        return [
            'rows' => [
                ['rank' => 1, 'name' => 'Alice Martin', 'status' => 'class', 'marks' => ['right', 'right', 'vote', 'right'], 'seen' => [true, true, true, true], 'right' => 3],
                ['rank' => 2, 'name' => 'Bruno Petit', 'status' => 'class', 'marks' => ['right', 'none', 'none', 'wrong'], 'seen' => [true, true, true, true], 'right' => 1],
                ['rank' => 3, 'name' => '=Zorro', 'status' => 'guest', 'marks' => ['none', 'wrong', 'vote', 'right'], 'seen' => [false, true, true, true], 'right' => 1],
                ['rank' => 4, 'name' => 'Chloé Durand', 'status' => 'account', 'marks' => ['wrong', 'right', 'vote', 'wrong'], 'seen' => [true, true, true, true], 'right' => 1],
            ],
            'scored' => 3,
            'graded' => [true, true, false, true],
        ];
    }
}
