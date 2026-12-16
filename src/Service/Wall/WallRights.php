<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Enum\WallGesture;
use App\Enum\WallRole;

/**
 * A wall's rights grid (design/validated/collaborative-walls-v2.md §4.2): for each row - teachers,
 * students, visitors - the gestures ticked. Stored as `Wall::$rights`, a JSON map of row => list of
 * gestures, and read through fromArray() alone, which refuses the whole grid at the first cell it
 * does not know: a half-read grid would open what nobody ticked.
 *
 * A visitor never runs a wall: `wall_edit` is not a cell of their row.
 */
final readonly class WallRights
{
    /** @param array<string, list<WallGesture>> $rows */
    private function __construct(private array $rows)
    {
    }

    /** Nothing ticked: the wall is read-only for everybody but its creator - the default. */
    public static function none(): self
    {
        return self::of([]);
    }

    /** « Contribution »: teachers and students add cards and comment. */
    public static function contribution(): self
    {
        $gestures = [WallGesture::CardCreate, WallGesture::Comment];

        return self::of(['teacher' => $gestures, 'student' => $gestures]);
    }

    /** « Collaboration »: teachers and students do everything but run the wall. */
    public static function collaboration(): self
    {
        $gestures = array_values(array_filter(WallGesture::cases(), static fn (WallGesture $gesture): bool => WallGesture::WallEdit !== $gesture));

        return self::of(['teacher' => $gestures, 'student' => $gestures]);
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @throws WallRefusal at the first row or gesture it does not know
     */
    public static function fromArray(array $data): self
    {
        $rows = [];
        foreach ($data as $row => $gestures) {
            $role = \is_string($row) ? WallRole::tryFrom($row) : null;
            if (null === $role || !$role->isGridRow() || !\is_array($gestures)) {
                throw new WallRefusal('wallInvalidRequestMessage');
            }
            foreach ($gestures as $value) {
                $gesture = \is_string($value) ? WallGesture::tryFrom($value) : null;
                if (null === $gesture || (WallRole::Visitor === $role && WallGesture::WallEdit === $gesture)) {
                    throw new WallRefusal('wallInvalidRequestMessage');
                }
                $rows[$role->value][] = $gesture;
            }
        }

        return self::of($rows);
    }

    /** @return array{teacher: list<string>, student: list<string>, visitor: list<string>} */
    public function toArray(): array
    {
        $values = fn (string $row): array => array_map(static fn (WallGesture $gesture): string => $gesture->value, $this->rows[$row]);

        return ['teacher' => $values('teacher'), 'student' => $values('student'), 'visitor' => $values('visitor')];
    }

    public function allows(WallRole $row, WallGesture $gesture): bool
    {
        return \in_array($gesture, $this->rows[$row->value] ?? [], true);
    }

    /** The same grid with nothing ticked for visitors: what a wall that is not public holds. */
    public function withoutVisitors(): self
    {
        return self::of([...$this->rows, 'visitor' => []]);
    }

    /** Does anybody but the creator write anything at all? */
    public function isReadOnly(): bool
    {
        return [] === array_merge(...array_values($this->rows));
    }

    /** @param array<string, list<WallGesture>> $rows */
    private static function of(array $rows): self
    {
        $normalized = [];
        foreach (WallRole::gridRows() as $role) {
            $ticked = $rows[$role->value] ?? [];
            // The order of the cases, each once: the stored form never depends on the order of the clicks.
            $normalized[$role->value] = array_values(array_filter(WallGesture::cases(), static fn (WallGesture $gesture): bool => \in_array($gesture, $ticked, true)));
        }

        return new self($normalized);
    }
}
