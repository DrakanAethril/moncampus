<?php

declare(strict_types=1);

namespace App\Tests\Service\Wall;

use App\Enum\WallAfterClose;
use App\Enum\WallWindowState;
use App\Service\Wall\WallWindow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The dates of a wall (design/validated/collaborative-walls-v2.md §6), read and never stored. */
class WallWindowTest extends TestCase
{
    #[DataProvider('moments')]
    public function testWhereAWallStands(?string $opensAt, ?string $closesAt, WallAfterClose $afterClose, WallWindowState $expected): void
    {
        $moment = static fn (?string $value): ?\DateTimeImmutable => null === $value ? null : new \DateTimeImmutable($value);

        self::assertSame($expected, WallWindow::state($moment($opensAt), $moment($closesAt), $afterClose, new \DateTimeImmutable('2027-01-12 18:00')));
    }

    /** @return iterable<string, array{?string, ?string, WallAfterClose, WallWindowState}> */
    public static function moments(): iterable
    {
        yield 'no date at all' => [null, null, WallAfterClose::Closed, WallWindowState::Open];
        yield 'a minute before it opens' => ['2027-01-12 18:01', null, WallAfterClose::Closed, WallWindowState::NotYetOpen];
        yield 'the minute it opens' => ['2027-01-12 18:00', null, WallAfterClose::Closed, WallWindowState::Open];
        yield 'a minute before it closes' => [null, '2027-01-12 18:01', WallAfterClose::Closed, WallWindowState::Open];
        yield 'the minute it closes' => [null, '2027-01-12 18:00', WallAfterClose::Closed, WallWindowState::Closed];
        yield 'closed, left to be read' => [null, '2027-01-12 18:00', WallAfterClose::ReadOnly, WallWindowState::ReadOnly];
        yield 'between the two' => ['2027-01-12 08:00', '2027-01-12 19:00', WallAfterClose::ReadOnly, WallWindowState::Open];
    }
}
