<?php

declare(strict_types=1);

namespace App\Tests\Service\ClassBoard;

use App\Entity\ClassBoard;
use App\Entity\Feedback;
use App\Entity\Program;
use App\Entity\User;
use App\Enum\FeedbackStatus;
use App\Repository\FeedbackRepository;
use App\Service\ClassBoard\ClassBoardFeedbacks;
use App\Service\ClassBoard\ClassBoardWidgetData;
use App\Service\Feedback\FeedbackPublicAddress;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The feedback widgets of a board: the public ones on any board, the ones reserved to a class on
 * that class's board alone, and nothing but how to answer.
 */
class ClassBoardFeedbacksTest extends TestCase
{
    private const string NOW = '2026-12-17 10:00';

    public function testTheWidgetShowsWhatItsPublicReads(): void
    {
        $data = $this->feedbacks([$this->feedback(4, 'Journée sécurité', '2026-12-17 08:00', '2026-12-18')])
            ->forBoard($this->board(), ['feedbackId' => 4], false);

        self::assertSame(ClassBoardWidgetData::OK, $data['state']);
        self::assertSame([
            'title' => 'Votre avis',
            'url' => 'https://example.test/feedback/ABCD',
            'address' => 'example.test/feedback/ABCD',
            'status' => FeedbackStatus::Open,
        ], $data['feedback']);
    }

    public function testAClosedFeedbackIsNoLongerOfferedButStaysWhereItWasPlaced(): void
    {
        $feedbacks = $this->feedbacks([
            $this->feedback(1, 'Clos', '2026-12-01', '2026-12-02'),
            $this->feedback(2, 'À venir', '2026-12-20', '2026-12-21'),
        ]);

        $free = $feedbacks->forBoard($this->board(), [], false);
        self::assertNull($free['feedback']);
        self::assertIsArray($free['feedbacks']);
        self::assertSame([2], array_column($free['feedbacks'], 'id'));

        $placed = $feedbacks->forBoard($this->board(), ['feedbackId' => 1], false);
        self::assertIsArray($placed['feedbacks']);
        self::assertSame([1, 2], array_column($placed['feedbacks'], 'id'));
        self::assertIsArray($placed['feedback']);
        self::assertSame(FeedbackStatus::Closed, $placed['feedback']['status']);
    }

    /** Deleted, or somebody else's: the repository only hands out the owner's own. */
    public function testAFeedbackThatIsNotTheOwnersSaysItsSourceIsGone(): void
    {
        self::assertSame(ClassBoardWidgetData::SOURCE_MISSING, $this->feedbacks([])->forBoard($this->board(), ['feedbackId' => 9], false)['state']);
    }

    public function testOnlyTheClassWidgetAsksForTheClass(): void
    {
        $program = $this->createStub(Program::class);
        $board = $this->board($program);
        $asked = [];
        $repository = $this->createStub(FeedbackRepository::class);
        $repository->method('findOwnedByReach')->willReturnCallback(static function (User $owner, ?Program $reservedTo) use (&$asked): array {
            $asked[] = $reservedTo;

            return [];
        });
        $feedbacks = new ClassBoardFeedbacks($repository, $this->address(), new MockClock(self::NOW));

        $feedbacks->forBoard($board, [], false);
        $feedbacks->forBoard($board, [], true);

        self::assertSame([null, $program], $asked);
    }

    /** @param list<Feedback> $owned */
    private function feedbacks(array $owned): ClassBoardFeedbacks
    {
        $repository = $this->createStub(FeedbackRepository::class);
        $repository->method('findOwnedByReach')->willReturn($owned);

        return new ClassBoardFeedbacks($repository, $this->address(), new MockClock(self::NOW));
    }

    private function address(): FeedbackPublicAddress
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(
            static fn (string $name, array $parameters): string => 'https://example.test/feedback/'.(\is_string($parameters['code'] ?? null) ? $parameters['code'] : ''),
        );

        return new FeedbackPublicAddress($urls);
    }

    private function board(?Program $program = null): ClassBoard
    {
        return new ClassBoard(new User('owner'), 'Tableau', $program);
    }

    private function feedback(int $id, string $name, string $opensAt, string $closesAt): Feedback
    {
        $feedback = new Feedback(new User('owner'), 'ABCD');
        $feedback->setName($name)->setPublicTitle('Votre avis')->setPeriod(new \DateTimeImmutable($opensAt), new \DateTimeImmutable($closesAt));
        (new \ReflectionProperty(Feedback::class, 'id'))->setValue($feedback, $id);

        return $feedback;
    }
}
