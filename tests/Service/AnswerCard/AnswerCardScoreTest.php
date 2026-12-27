<?php

declare(strict_types=1);

namespace App\Tests\Service\AnswerCard;

use App\Entity\AnswerCardQuestion;
use App\Entity\AnswerCardSession;
use App\Entity\Cohort;
use App\Entity\Program;
use App\Entity\SchoolYear;
use App\Entity\Section;
use App\Entity\Track;
use App\Entity\User;
use App\Enum\AnswerCardCountedVote;
use App\Enum\AnswerCardMissedCard;
use App\Enum\AnswerCardMode;
use App\Enum\QuestionType;
use App\Service\AnswerCard\AnswerCardQuizReader;
use App\Service\AnswerCard\AnswerCardScore;
use PHPUnit\Framework\TestCase;

class AnswerCardScoreTest extends TestCase
{
    /** @var list<AnswerCardQuestion> */
    private array $questions;

    protected function setUp(): void
    {
        $program = new Program('Formation', 'F-1', new Cohort('Classe', new Track('Filière', new Section('Section'))), new SchoolYear(new \DateTimeImmutable('-1 month'), new \DateTimeImmutable('+1 month')));
        $session = new AnswerCardSession(new User('prof'), $program, AnswerCardMode::Flash, '', []);
        $this->questions = [
            // Voted twice. Unit 2 was not read again the second time.
            (new AnswerCardQuestion($session, 0, '', ['', '']))->setCorrectOption(0)->setVotes(0, [0 => 0, 1 => 1, 2 => 0])->setVotes(1, [0 => 1, 1 => 0]),
            // Unit 1 was not read.
            (new AnswerCardQuestion($session, 1, '', ['', '']))->setCorrectOption(1)->setVotes(0, [0 => 1, 2 => 0]),
            // Nobody said what was right.
            (new AnswerCardQuestion($session, 2, '', ['', '']))->setVotes(0, [0 => 0, 1 => 0, 2 => 0]),
        ];
    }

    public function testTheFirstVoteCountsUnlessToldOtherwise(): void
    {
        self::assertSame(['right' => 2, 'read' => 2, 'counted' => 2], $this->score(0));
        self::assertSame(['right' => 1, 'read' => 2, 'counted' => 2], $this->score(0, AnswerCardCountedVote::Last));
    }

    public function testACardNotReadAgainKeepsItsFirstVote(): void
    {
        self::assertSame(1, $this->score(2, AnswerCardCountedVote::Last)['right']);
    }

    public function testAMissedCardIsWrongOrLeftOut(): void
    {
        self::assertSame(['right' => 1, 'read' => 1, 'counted' => 2], $this->score(1, AnswerCardCountedVote::Last));
        self::assertSame(['right' => 1, 'read' => 1, 'counted' => 1], $this->score(1, AnswerCardCountedVote::Last, AnswerCardMissedCard::Ignored));
        self::assertSame(['right' => 0, 'read' => 0, 'counted' => 2], $this->score(7));
    }

    public function testTheRatesReadTheCardsReadAlone(): void
    {
        self::assertSame([67, 50], [AnswerCardScore::rate($this->questions[0], 0), AnswerCardScore::rate($this->questions[0], 1)]);
        self::assertNull(AnswerCardScore::rate($this->questions[1], 1));
        self::assertNull(AnswerCardScore::rate($this->questions[2], 0));
        self::assertSame(['first' => 59, 'last' => 50], AnswerCardScore::overall($this->questions));
        self::assertNull(AnswerCardScore::overall([$this->questions[2]]));
        self::assertSame([2, 1], AnswerCardScore::tally($this->questions[0]->getFirstVotes(), 2));
        self::assertTrue(AnswerCardScore::votedTwice($this->questions));
    }

    public function testACardHasFourSidesAndOneAnswer(): void
    {
        self::assertTrue(AnswerCardQuizReader::isPlayable(QuestionType::Qcm, 4, 1));
        self::assertFalse(AnswerCardQuizReader::isPlayable(QuestionType::Qcm, 5, 1));
        self::assertFalse(AnswerCardQuizReader::isPlayable(QuestionType::Qcm, 4, 2));
        self::assertFalse(AnswerCardQuizReader::isPlayable(QuestionType::Numerique, 1, 1));
    }

    /** @return array{right: int, read: int, counted: int} */
    private function score(int $unit, AnswerCardCountedVote $counted = AnswerCardCountedVote::First, AnswerCardMissedCard $missed = AnswerCardMissedCard::Wrong): array
    {
        return AnswerCardScore::of($this->questions, $unit, $counted, $missed);
    }
}
