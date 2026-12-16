<?php

declare(strict_types=1);

namespace App\Tests\Service\Feedback;

use App\Entity\FeedbackElement;
use App\Enum\FeedbackElementType;
use App\Service\Feedback\FeedbackCsvExporter;
use App\Service\Feedback\FeedbackElementResult;
use App\Service\Feedback\FeedbackResults;
use PHPUnit\Framework\TestCase;

/** The figures, and the CSV they travel in. */
class FeedbackResultsTest extends TestCase
{
    use FeedbackElements;

    /** @param list<int|string|list<string>> $answers one per person */
    private function figures(FeedbackElement $element, array $answers): FeedbackElementResult
    {
        return (new FeedbackResults())->of([$element], $this->rows($element, $answers))[0];
    }

    /**
     * @param list<int|string|list<string>> $answers
     *
     * @return list<array{id: int, elementId: int, displayKey: string, number: int|null, text: string|null, picks: list<string>|null, masked: bool}>
     */
    private function rows(FeedbackElement $element, array $answers, bool $masked = false): array
    {
        $rows = [];
        foreach ($answers as $index => $answer) {
            $rows[] = [
                'id' => $index + 1,
                'elementId' => (int) $element->getId(),
                'displayKey' => 'k'.(9 - $index),
                'number' => \is_int($answer) ? $answer : null,
                'text' => \is_string($answer) ? $answer : null,
                'picks' => \is_array($answer) ? $answer : null,
                'masked' => $masked,
            ];
        }

        return $rows;
    }

    public function testARatingHasAnAverageAndItsTenBars(): void
    {
        $result = $this->figures($this->element(1, FeedbackElementType::Rating), [7, 8, 8, 10]);

        self::assertSame(8.3, $result->average, 'one decimal, 8.25 rounded up');
        self::assertSame(4, $result->answered);
        self::assertCount(10, $result->bars);
        self::assertSame([2, 50, 100], [$result->bars[7]->count, $result->bars[7]->share, $result->bars[7]->length]);
        self::assertSame([1, 25, 50], [$result->bars[9]->count, $result->bars[9]->share, $result->bars[9]->length]);
    }

    public function testAnElementNobodyAnsweredDividesByNothing(): void
    {
        foreach (FeedbackElementType::cases() as $type) {
            $result = $this->figures($this->element(1, $type, $this->options('a', 'b', 'c') + ['top' => 2]), []);

            self::assertSame(0, $result->answered);
            self::assertNull($result->average);
        }
    }

    public function testASingleChoiceKeepsItsAuthorsOrderAndAMultipleOneIsRead(): void
    {
        $choice = $this->figures($this->element(1, FeedbackElementType::Choice, $this->options('slow', 'right', 'fast')), [['right'], ['right'], ['fast']]);
        self::assertSame(['SLOW', 'RIGHT', 'FAST'], array_column($choice->bars, 'label'));
        self::assertSame([0, 67, 33], array_column($choice->bars, 'share'));

        $multi = $this->figures($this->element(1, FeedbackElementType::Multi, $this->options('a', 'b', 'c')), [['a', 'c'], ['c'], ['c', 'b']]);
        self::assertSame(['C', 'A', 'B'], array_column($multi->bars, 'label'), 'the most ticked first, then the author’s order');
        self::assertSame([100, 33, 33], array_column($multi->bars, 'share'), 'shares of the people, not of the ticks');
    }

    public function testATopIsRankedOnPointsThenOnFirstPlaces(): void
    {
        $element = $this->element(1, FeedbackElementType::Top, $this->options('a', 'b', 'c', 'd') + ['top' => 3]);
        // a: 3+1 = 4, once first. b: 2+2 = 4, never first. c: 1+3 = 4, once first. d: nothing.
        $result = $this->figures($element, [['a', 'b', 'c'], ['c', 'b', 'a']]);

        self::assertSame(['A', 'C', 'B', 'D'], array_column($result->bars, 'label'));
        self::assertSame([4, 4, 4, 0], array_column($result->bars, 'points'));
        self::assertSame([1, 1, 0, 0], array_column($result->bars, 'first'));
    }

    public function testMessagesComeInTheirRandomOrderAndAHiddenOneStaysCounted(): void
    {
        $element = $this->element(1, FeedbackElementType::Text);
        $rows = $this->rows($element, ['premier arrivé', 'deuxième']);
        $rows[0]['masked'] = true;
        $result = (new FeedbackResults())->of([$element], $rows)[0];

        self::assertSame(['deuxième', 'premier arrivé'], array_column($result->messages, 'text'));
        self::assertSame(['deuxième'], array_column($result->shownMessages(), 'text'));
        self::assertSame(2, $result->answered);
    }

    public function testTheCsvHasOneLinePerPersonAndRunsNoFormula(): void
    {
        $rating = $this->element(1, FeedbackElementType::Rating);
        $top = $this->element(2, FeedbackElementType::Top, $this->options('a', 'b', 'c') + ['top' => 2]);
        $text = $this->element(3, FeedbackElementType::Text);
        $day = new \DateTimeImmutable('2026-12-16');

        $csv = (new FeedbackCsvExporter())->export(
            [$rating, $top, $text],
            [['displayKey' => 'k8', 'answeredOn' => $day], ['displayKey' => 'k9', 'answeredOn' => $day]],
            [...$this->rows($rating, [7, 9]), ...$this->rows($top, [['c', 'a']]), ...$this->rows($text, ["=HYPERLINK(\"x\")\nfin"])],
        );

        self::assertSame(
            "\u{FEFF}\"Jour\";\"Question 1\";\"Question 2\";\"Question 3\"\r\n"
            ."\"16/12/2026\";\"9\";\"\";\"\"\r\n"
            ."\"16/12/2026\";\"7\";\"1. C, 2. A\";\"'=HYPERLINK(\"\"x\"\") fin\"\r\n",
            $csv,
        );
        self::assertStringNotContainsString('secret', (new FeedbackCsvExporter())->export([$text], [['displayKey' => 'k9', 'answeredOn' => $day]], $this->rows($text, ['secret'], masked: true)));
    }
}
