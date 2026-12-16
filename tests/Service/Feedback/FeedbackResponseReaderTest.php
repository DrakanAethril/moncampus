<?php

declare(strict_types=1);

namespace App\Tests\Service\Feedback;

use App\Enum\FeedbackElementType;
use App\Service\Feedback\FeedbackRefusal;
use App\Service\Feedback\FeedbackResponseReader;
use App\Service\Feedback\FeedbackResponseRefused;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A questionnaire is taken whole, or refused whole at its first impossible value. */
class FeedbackResponseReaderTest extends TestCase
{
    use FeedbackElements;

    public function testEachKindOfAnswerIsRead(): void
    {
        $given = (new FeedbackResponseReader())->read([
            $this->element(1, FeedbackElementType::Rating),
            $this->element(2, FeedbackElementType::Stars),
            $this->element(3, FeedbackElementType::Choice, $this->options('a', 'b')),
            $this->element(4, FeedbackElementType::Multi, $this->options('a', 'b', 'c') + ['max' => 2]),
            $this->element(5, FeedbackElementType::Top, $this->options('a', 'b', 'c') + ['top' => 2]),
            $this->element(6, FeedbackElementType::Text),
        ], [1 => 10, 2 => 1, 3 => ['b'], 4 => ['c', 'a'], 5 => ['c', 'a'], 6 => "  Merci.\r\nÀ bientôt\u{0007} "]);

        self::assertSame([10, 1, null, null, null, null], array_column($given, 'number'));
        self::assertSame([['b'], ['c', 'a'], ['c', 'a']], \array_slice(array_column($given, 'picks'), 2, 3), 'a Top X keeps its order');
        self::assertSame("Merci.\nÀ bientôt", $given[5]->text);
    }

    public function testAnOptionalElementLeftOutIsSimplyAbsent(): void
    {
        $given = (new FeedbackResponseReader())->read([
            $this->element(1, FeedbackElementType::Rating),
            $this->element(2, FeedbackElementType::Text, required: false),
            $this->element(3, FeedbackElementType::Multi, $this->options('a', 'b'), required: false),
        ], [1 => 4, 2 => '   ', 3 => []]);

        self::assertCount(1, $given);
    }

    /** @param array<array-key, mixed> $answers */
    #[DataProvider('impossibleAnswers')]
    public function testAnythingImpossibleRefusesTheWhole(array $answers): void
    {
        $elements = [
            $this->element(1, FeedbackElementType::Rating, required: false),
            $this->element(2, FeedbackElementType::Choice, $this->options('a', 'b'), required: false),
            $this->element(3, FeedbackElementType::Multi, $this->options('a', 'b', 'c') + ['max' => 2], required: false),
            $this->element(4, FeedbackElementType::Top, $this->options('a', 'b', 'c') + ['top' => 2], required: false),
            $this->element(5, FeedbackElementType::Text, required: false),
        ];

        try {
            (new FeedbackResponseReader())->read($elements, $answers);
            self::fail('It was taken.');
        } catch (FeedbackResponseRefused $refused) {
            self::assertSame(FeedbackRefusal::Impossible, $refused->refusal);
        }
    }

    /** @return iterable<string, array{array<array-key, mixed>}> */
    public static function impossibleAnswers(): iterable
    {
        yield 'a rating of zero' => [[1 => 0]];
        yield 'a rating of eleven' => [[1 => 11]];
        yield 'a rating in words' => [[1 => '7']];
        yield 'two choices where one is asked' => [[2 => ['a', 'b']]];
        yield 'an option of no element' => [[2 => ['z']]];
        yield 'more than the ceiling' => [[3 => ['a', 'b', 'c']]];
        yield 'the same option twice' => [[3 => ['a', 'a']]];
        yield 'an unfinished top' => [[4 => ['a']]];
        yield 'a text that is too long' => [[5 => str_repeat('é', 501)]];
        yield 'a text that is a list' => [[5 => ['a']]];
        yield 'an element of another feedback' => [[1 => 5, 99 => 5]];
        yield 'nothing at all' => [[]];
    }

    public function testARequiredElementLeftOutIsRefused(): void
    {
        $this->expectException(FeedbackResponseRefused::class);

        (new FeedbackResponseReader())->read([$this->element(1, FeedbackElementType::Rating), $this->element(2, FeedbackElementType::Stars)], [1 => 5]);
    }
}
