<?php

declare(strict_types=1);

namespace App\SeriousGame;

use App\Entity\Program;
use App\Entity\SeriousGame;
use App\Entity\User;
use App\Enum\SeriousGameSessionMode;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The figures of the whole (design/validated/serious-games.md §1.9), **no name**: per class and per
 * game, how many students played, the median of lit units, the series (or tickets) finished in the
 * last seven days, the final tests played - and per game the same figures over the classes read.
 * Read by staff, staff-lead and administrators (SeriousGameVoter::READ_AGGREGATE), and by a teacher
 * for their own classes on the results screen.
 *
 * Two grouped queries for every class and every game together: PHP pas à pas and SQL pas à pas
 * write a session per level, and loading each one per class and per game made the screen the
 * heaviest of the platform.
 *
 * @phpstan-type Cell array{students: int, players: int, medianLit: int, week: int, finals: int}
 * @phpstan-type GameTotal array{players: int, classes: int, week: int, finals: int}
 */
final readonly class SeriousGameAggregates
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @param list<SeriousGame> $games
     * @param list<Program>     $programs
     *
     * @return array{cells: array<int, array<int, Cell>>, games: array<int, GameTotal>} program id => game id => cell; game id => total
     */
    public function overview(array $games, array $programs): array
    {
        /** @var array<int, list<int>> $rosters program id => student ids */
        $rosters = [];
        foreach ($programs as $program) {
            $rosters[(int) $program->getId()] = array_values(array_map(static fn (User $u): int => (int) $u->getId(), $program->getStudents()->toArray()));
        }
        $ids = array_values(array_unique(array_merge(...array_values($rosters) ?: [[]])));
        [$lit, $sessions] = [] === $ids || [] === $games ? [[], []] : [$this->litCounts($games, $ids), $this->sessionCounts($ids)];

        $cells = [];
        $totals = [];
        foreach ($games as $game) {
            $gameId = (int) $game->getId();
            $players = [];
            $classes = 0;
            foreach ($rosters as $programId => $students) {
                $cell = self::cell($students, $lit[$gameId] ?? [], $sessions[$gameId] ?? []);
                $cells[$programId][$gameId] = $cell;
                $classes += $cell['players'] > 0 ? 1 : 0;
                foreach ($students as $student) {
                    if (($sessions[$gameId][$student]['ended'] ?? 0) > 0) {
                        $players[$student] = true;
                    }
                }
            }
            $week = 0;
            $finals = 0;
            foreach (array_keys($players) as $player) {
                $week += $sessions[$gameId][$player]['week'];
                $finals += $sessions[$gameId][$player]['finals'];
            }
            $totals[$gameId] = ['players' => \count($players), 'classes' => $classes, 'week' => $week, 'finals' => $finals];
        }

        return ['cells' => $cells, 'games' => $totals];
    }

    /**
     * The figures of one class in one game, from each player's counts.
     *
     * @param list<int>                                                $students
     * @param array<int, int>                                          $lit      player => lit units
     * @param array<int, array{ended: int, week: int, finals: int}> $sessions player => counts
     *
     * @return Cell
     */
    public static function cell(array $students, array $lit, array $sessions): array
    {
        $litCounts = [];
        $players = 0;
        $week = 0;
        $finals = 0;
        foreach ($students as $student) {
            $litCounts[] = $lit[$student] ?? 0;
            $counts = $sessions[$student] ?? null;
            if (null !== $counts && $counts['ended'] > 0) {
                ++$players;
                $week += $counts['week'];
                $finals += $counts['finals'];
            }
        }
        sort($litCounts);

        return [
            'students' => \count($students),
            'players' => $players,
            'medianLit' => [] === $litCounts ? 0 : $litCounts[intdiv(\count($litCounts), 2)],
            'week' => $week,
            'finals' => $finals,
        ];
    }

    /**
     * Lit units per game and player. A unit of a series is lit at the game's `litAt`; a ticket of a
     * scenario counts once closed, whatever its stars (1 to 3).
     *
     * @param list<SeriousGame> $games
     * @param list<int>         $players
     *
     * @return array<int, array<int, int>> game id => player => lit units
     */
    private function litCounts(array $games, array $players): array
    {
        $litAt = [];
        foreach ($games as $game) {
            $litAt[(int) $game->getId()] = $game->isScenario() ? 1 : SeriousGamePlay::manifest($game)->litAt();
        }
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT game_id, player_id, best, COUNT(*) AS units FROM serious_game_unit_state
             WHERE player_id IN (:players) AND best IS NOT NULL GROUP BY game_id, player_id, best',
            ['players' => $players],
            ['players' => ArrayParameterType::INTEGER],
        );
        $out = [];
        foreach ($rows as $row) {
            /** @var array{game_id: int|string, player_id: int|string, best: int|string, units: int|string} $row */
            $game = (int) $row['game_id'];
            if (isset($litAt[$game]) && (int) $row['best'] >= $litAt[$game]) {
                $out[$game][(int) $row['player_id']] = ($out[$game][(int) $row['player_id']] ?? 0) + (int) $row['units'];
            }
        }

        return $out;
    }

    /**
     * Finished sessions per game and player: all of them, those of the last seven days that were
     * a series or a ticket, and the final tests.
     *
     * @param list<int> $players
     *
     * @return array<int, array<int, array{ended: int, week: int, finals: int}>> game id => player => counts
     */
    private function sessionCounts(array $players): array
    {
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT game_id, player_id, COUNT(*) AS ended,
                    SUM(CASE WHEN mode IN (:played) AND score IS NOT NULL AND ended_at >= :week THEN 1 ELSE 0 END) AS week,
                    SUM(CASE WHEN mode = :final THEN 1 ELSE 0 END) AS finals
             FROM serious_game_session WHERE player_id IN (:players) AND ended_at IS NOT NULL GROUP BY game_id, player_id',
            [
                'players' => $players,
                'played' => [SeriousGameSessionMode::Series->value, SeriousGameSessionMode::Ticket->value],
                'week' => new \DateTimeImmutable('-7 days')->format('Y-m-d H:i:s'),
                'final' => SeriousGameSessionMode::Final->value,
            ],
            ['players' => ArrayParameterType::INTEGER, 'played' => ArrayParameterType::STRING],
        );
        $out = [];
        foreach ($rows as $row) {
            /** @var array{game_id: int|string, player_id: int|string, ended: int|string, week: int|string|null, finals: int|string|null} $row */
            $counts = ['ended' => (int) $row['ended'], 'week' => (int) $row['week'], 'finals' => (int) $row['finals']];
            $out[(int) $row['game_id']][(int) $row['player_id']] = $counts;
        }

        return $out;
    }
}
