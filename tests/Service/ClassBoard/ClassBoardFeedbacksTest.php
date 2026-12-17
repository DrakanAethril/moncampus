<?php

declare(strict_types=1);

namespace App\Tests\Service\ClassBoard;

use App\Entity\ClassBoard;
use App\Entity\Feedback;
use App\Entity\Program;
use App\Entity\User;
use App\Enum\FeedbackStatus;
use App\Repository\FeedbackRepository;
use App\Repository\FileLibraryNodeRepository;
use App\Repository\GroupBatchRepository;
use App\Repository\RandomDrawRepository;
use App\Repository\SeanceTemplateRepository;
use App\Service\ClassBoard\ClassBoardFeedbacks;
use App\Service\ClassBoard\ClassBoardSources;
use App\Service\ClassBoard\ClassBoardWidgetData;
use App\Service\Feedback\FeedbackPublicAddress;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The feedback widgets of a board: the public ones on any board, the ones reserved to a class on
 * that class's board alone, and nothing but how to answer.
 */
class ClassBoardFeedbacksTest extends TestCase
{
    private const string NOW = '2026-12-17 10:00';

    private User $viewer;

    protected function setUp(): void
    {
        $this->viewer = new User('owner');
    }

    public function testTheWidgetShowsWhatItsPublicReads(): void
    {
        $data = $this->feedbacks([$this->feedback(4, 'Journée sécurité', '2026-12-17 08:00', '2026-12-18')])
            ->forBoard($this->board(), ['feedbackId' => 4], false, $this->viewer);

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

        $free = $feedbacks->forBoard($this->board(), [], false, $this->viewer);
        self::assertNull($free['feedback']);
        self::assertIsArray($free['feedbacks']);
        self::assertSame([2], array_column($free['feedbacks'], 'id'));

        $placed = $feedbacks->forBoard($this->board(), ['feedbackId' => 1], false, $this->viewer);
        self::assertIsArray($placed['feedbacks']);
        self::assertSame([1, 2], array_column($placed['feedbacks'], 'id'));
        self::assertIsArray($placed['feedback']);
        self::assertSame(FeedbackStatus::Closed, $placed['feedback']['status']);
    }

    /** Deleted, or somebody else's: the repository only hands out the owner's own. */
    public function testAFeedbackThatIsNotTheOwnersSaysItsSourceIsGone(): void
    {
        self::assertSame(ClassBoardWidgetData::SOURCE_MISSING, $this->feedbacks([])->forBoard($this->board(), ['feedbackId' => 9], false, $this->viewer)['state']);
    }

    public function testOnlyTheClassWidgetAsksForTheClass(): void
    {
        $program = $this->createStub(Program::class);
        $board = $this->board($program);
        $asked = [];
        $repository = $this->createStub(FeedbackRepository::class);
        $repository->method('findByReach')->willReturnCallback(static function (User $owner, ?Program $reservedTo) use (&$asked): array {
            $asked[] = $reservedTo;

            return [];
        });
        $feedbacks = new ClassBoardFeedbacks($repository, $this->address(), new MockClock(self::NOW), $this->sources($repository));

        $feedbacks->forBoard($board, [], false, $this->viewer);
        $feedbacks->forBoard($board, [], true, $this->viewer);

        self::assertSame([null, $program], $asked);
    }

    /** Placed by a colleague who works on the board, it shows to everybody on it - and to them alone. */
    public function testTheFeedbackAColleaguePlacedShowsWithTheBoard(): void
    {
        $colleague = new User('colleague');
        $repository = $this->createStub(FeedbackRepository::class);
        $repository->method('findByReach')->willReturn([]);
        $repository->method('find')->willReturn($this->feedback(7, 'Le sien', '2026-12-17 08:00', '2026-12-18', $colleague));
        $feedbacks = new ClassBoardFeedbacks($repository, $this->address(), new MockClock(self::NOW), $this->sources($repository));

        $board = $this->board()->shareWith([$colleague]);
        self::assertSame(ClassBoardWidgetData::SOURCE_MISSING, $this->stateOf($feedbacks, $board, 7));

        $board->setLayout([['id' => 'w1', 'type' => 'feedback', 'config' => ['feedbackId' => 7]]]);
        $placed = $feedbacks->forBoard($board, ['feedbackId' => 7], false, $this->viewer);
        self::assertSame(ClassBoardWidgetData::OK, $placed['state']);
        self::assertIsArray($placed['feedbacks']);
        self::assertSame([7], array_column($placed['feedbacks'], 'id'));

        $board->shareWith([]);
        self::assertSame(ClassBoardWidgetData::SOURCE_MISSING, $this->stateOf($feedbacks, $board, 7));
    }

    /** Placed by somebody it is shared with: its author need not work on the board. */
    public function testAFeedbackSharedWithSomebodyOfTheBoardShowsWithIt(): void
    {
        $colleague = new User('colleague');
        $feedback = $this->feedback(7, 'Partagé', '2026-12-17 08:00', '2026-12-18', new User('author'));
        $repository = $this->createStub(FeedbackRepository::class);
        $repository->method('findByReach')->willReturn([]);
        $repository->method('find')->willReturn($feedback);
        $feedbacks = new ClassBoardFeedbacks($repository, $this->address(), new MockClock(self::NOW), $this->sources($repository));
        $board = $this->board()->shareWith([$colleague])->setLayout([['id' => 'w1', 'type' => 'feedback', 'config' => ['feedbackId' => 7]]]);

        self::assertSame(ClassBoardWidgetData::SOURCE_MISSING, $this->stateOf($feedbacks, $board, 7));
        $feedback->shareWith([$colleague]);
        self::assertSame(ClassBoardWidgetData::OK, $this->stateOf($feedbacks, $board, 7));
    }

    private function stateOf(ClassBoardFeedbacks $feedbacks, ClassBoard $board, int $feedbackId): mixed
    {
        return $feedbacks->forBoard($board, ['feedbackId' => $feedbackId], false, $this->viewer)['state'];
    }

    private function sources(FeedbackRepository $repository): ClassBoardSources
    {
        return new ClassBoardSources(
            $this->createStub(FileLibraryNodeRepository::class),
            $this->createStub(SeanceTemplateRepository::class),
            $this->createStub(GroupBatchRepository::class),
            $this->createStub(RandomDrawRepository::class),
            $repository,
            $this->createStub(AuthorizationCheckerInterface::class),
        );
    }

    /** @param list<Feedback> $owned */
    private function feedbacks(array $owned): ClassBoardFeedbacks
    {
        $repository = $this->createStub(FeedbackRepository::class);
        $repository->method('findByReach')->willReturn($owned);

        return new ClassBoardFeedbacks($repository, $this->address(), new MockClock(self::NOW), $this->sources($repository));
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
        return new ClassBoard($this->viewer, 'Tableau', $program);
    }

    private function feedback(int $id, string $name, string $opensAt, string $closesAt, ?User $owner = null): Feedback
    {
        $feedback = new Feedback($owner ?? $this->viewer, 'ABCD');
        $feedback->setName($name)->setPublicTitle('Votre avis')->setPeriod(new \DateTimeImmutable($opensAt), new \DateTimeImmutable($closesAt));
        (new \ReflectionProperty(Feedback::class, 'id'))->setValue($feedback, $id);

        return $feedback;
    }
}
