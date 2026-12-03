<?php

declare(strict_types=1);

namespace App\SeriousGame\Stats;

use App\Entity\Program;
use App\Entity\SchoolYear;
use App\Entity\SeriousGame;
use App\Entity\SeriousGameProgress;
use App\Entity\SeriousGameSession;
use App\Entity\SeriousGameUnitState;
use App\Entity\User;
use App\Enum\SeriousGameSessionMode;
use App\SeriousGame\Rules\AcquisitionRules;
use App\SeriousGame\Scenario\ScenarioStep;
use App\SeriousGame\Scenario\ScenarioStepKind;
use App\SeriousGame\SeriousGamePlay;
use App\SeriousGame\SeriousGameScenarioPlay;
use App\Service\SeriousGame\SeriousGameRules;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The statistics of a serious game (design/validated/serious-games-neko-con.md §6), for every game
 * and both mechanics, on the establishment or on one class, over a school year:
 *
 * - **usage**, read on the sessions and their answers: different players per week, sessions, time
 *   played (pauses of more than ten minutes left out), days of activity, the share played on school
 *   time;
 * - **progression**: the funnel by chapter - how many start, reach each act or constellation,
 *   finish - and the units most often left;
 * - **the analysis of the units**: for a scenario, per ticket, success at the first try, deliveries,
 *   the share asking for help, the median time, the criteria that fail most, and for each question
 *   the spread of the options chosen first; for a series, the success per unit and its typical
 *   errors;
 * - **per class, the list of the students** - played or not, last activity, time played, chapter
 *   reached, units succeeded -, sorted by name or last activity, never by score;
 * - the comparison from one school year to another.
 *
 * Read by every teacher and the administrator (SeriousGameVoter::READ_STATS), with the names. **Only
 * students count**: an adult plays without being counted. Who gets what wrong stays the reading of
 * a student (§5): no misconception is attached to a name here.
 *
 * **The answers are never held in memory.** PHP pas à pas and SQL pas à pas write seven to twelve
 * answers a level: a class that plays them for a few weeks is tens of thousands of rows, and holding
 * each one as an array with its objects took the page past production's memory limit (measured: 252
 * MiB at 87 000 answers). They are read row by row (`scan()`) into the counters each block needs.
 *
 * @phpstan-type SessionRow array{player: int, session: int, mode: string, unit: ?string, at: int, endedAt: ?int, score: ?int}
 * @phpstan-type TicketTally array{players: array<int, array{errors: int, fixes: int, at: list<int>}>, refused: array<string, int>, first: array<string, array<int, int>>}
 * @phpstan-type UnitTally array{players: array<int, true>, answers: int, ok: int, errors: array<string, int>}
 */
final readonly class SeriousGameStatistics
{
    /** How many weeks the « players per week » row shows. */
    public const int WEEKS = 12;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private SeriousGamePlay $play,
    ) {
    }

    /** @return array<string, mixed> */
    public function forGame(SeriousGame $game, ?Program $program, ?SchoolYear $year): array
    {
        [$from, $to] = self::window($year);
        $students = null === $program ? $this->playersOf($game) : self::studentsOf($program);
        $ids = array_map(static fn (User $u): int => (int) $u->getId(), $students);
        $sessions = $this->sessions($game, $ids, $from, $to);
        $states = $this->states($game, $ids);

        $moments = [];
        foreach ($sessions as $session) {
            $moments[$session['player']][] = $session['at'];
            if (null !== $session['endedAt']) {
                $moments[$session['player']][] = $session['endedAt'];
            }
        }
        $tally = $this->scan($game, $ids, $from, $to, $moments);

        $out = [
            'usage' => self::usage($moments, \count($sessions), $to),
            'progression' => $game->isScenario() ? $this->scenarioProgression($game, $sessions, $states) : $this->seriesProgression($game, $sessions, $states),
            'units' => $game->isScenario() ? $this->scenarioUnits($game, $tally, $sessions, $states) : $this->seriesUnits($game, $tally),
            'students' => null === $program ? [] : $this->studentRows($game, $students, $moments, $sessions, $states),
            'population' => \count($students),
        ];

        return $out;
    }

    /**
     * One line per school year: players, sessions, answers and the players who finished.
     *
     * @param list<SchoolYear> $years
     *
     * @return list<array{year: SchoolYear, players: int, sessions: int, answers: int}>
     */
    public function years(SeriousGame $game, ?Program $program, array $years): array
    {
        $students = null === $program ? $this->playersOf($game) : self::studentsOf($program);
        $ids = array_map(static fn (User $u): int => (int) $u->getId(), $students);
        $rows = [];
        foreach ($years as $year) {
            [$from, $to] = self::window($year);
            $rows[] = ['year' => $year, ...$this->counts($game, $ids, $from, $to)];
        }

        return $rows;
    }

    /**
     * @param array<int, list<int>> $moments player => moments
     *
     * @return array<string, mixed>
     */
    private static function usage(array $moments, int $sessions, ?\DateTimeImmutable $to): array
    {
        $weeks = [];
        $days = 0;
        $split = ['school' => 0, 'outside' => 0];
        $perPlayer = [];
        foreach ($moments as $player => $list) {
            $playerDays = [];
            foreach ($list as $moment) {
                $weeks[PlayStats::week($moment)][$player] = true;
                $playerDays[PlayStats::day($moment)] = true;
            }
            $days += \count($playerDays);
            $s = PlayStats::schoolSplit($list);
            $split['school'] += $s['school'];
            $split['outside'] += $s['outside'];
            $perPlayer[] = $s['school'] + $s['outside'];
        }

        // The last weeks up to the end of the window (today when it is not over), empty ones shown.
        $end = null === $to || $to > new \DateTimeImmutable() ? new \DateTimeImmutable() : $to;
        $perWeek = [];
        for ($i = self::WEEKS - 1; $i >= 0; --$i) {
            $week = PlayStats::week($end->modify('-'.$i.' weeks')->getTimestamp());
            $perWeek[] = ['week' => $week, 'players' => \count($weeks[$week] ?? [])];
        }
        $total = $split['school'] + $split['outside'];

        return [
            'players' => \count($moments),
            'sessions' => $sessions,
            'seconds' => $total,
            'medianSeconds' => PlayStats::median($perPlayer),
            'days' => $days,
            'daysPerPlayer' => [] === $moments ? null : $days / \count($moments),
            'schoolShare' => 0 === $total ? null : (float) $split['school'] / $total,
            'perWeek' => $perWeek,
        ];
    }

    /**
     * @param list<SessionRow> $sessions
     * @param array<int, array<string, SeriousGameUnitState>>                                                           $states
     *
     * @return array<string, mixed>
     */
    private function scenarioProgression(SeriousGame $game, array $sessions, array $states): array
    {
        $scenario = SeriousGameScenarioPlay::scenario($game);
        $started = array_unique(array_column($sessions, 'player'));
        $steps = [['label' => 'seriousGameFunnelStarted', 'params' => [], 'players' => \count($started)]];
        $final = null;
        foreach ($scenario->tickets() as $ticket) {
            $final = $ticket->final ? $ticket : $final;
        }
        foreach ($scenario->acts() as $act) {
            $ticketIds = array_map(static fn ($t): string => $t->id, $scenario->ticketsOfAct($act['n']));
            $reached = 0;
            foreach ($states as $playerStates) {
                $reached += array_any($ticketIds, static fn (string $id): bool => null !== ($playerStates[$id] ?? null) && ($playerStates[$id]->isOnTheBoard() || null !== $playerStates[$id]->getBest())) ? 1 : 0;
            }
            $steps[] = ['label' => 'seriousGameFunnelAct', 'params' => ['%n%' => $act['n'], '%title%' => $act['title']], 'players' => $reached];
        }
        $finished = 0;
        foreach ($states as $playerStates) {
            $finished += null !== $final && null !== ($playerStates[$final->id] ?? null)?->getBest() ? 1 : 0;
        }
        $steps[] = ['label' => 'seriousGameFunnelFinished', 'params' => [], 'players' => $finished];

        $left = [];
        foreach ($scenario->tickets() as $ticket) {
            $count = 0;
            foreach ($states as $playerStates) {
                $count += 'doing' === ($playerStates[$ticket->id] ?? null)?->getStatus()?->value ? 1 : 0;
            }
            if ($count > 0) {
                $left[] = ['unit' => $ticket->id.' · '.$ticket->title, 'players' => $count];
            }
        }
        usort($left, static fn (array $a, array $b): int => $b['players'] <=> $a['players']);

        return ['funnel' => $steps, 'left' => \array_slice($left, 0, 8)];
    }

    /**
     * @param list<SessionRow> $sessions
     * @param array<int, array<string, SeriousGameUnitState>>                                                           $states
     *
     * @return array<string, mixed>
     */
    private function seriesProgression(SeriousGame $game, array $sessions, array $states): array
    {
        $manifest = SeriousGamePlay::manifest($game);
        $started = array_unique(array_column($sessions, 'player'));
        $steps = [['label' => 'seriousGameFunnelStarted', 'params' => [], 'players' => \count($started)]];
        foreach ($manifest->chapters() as $chapter) {
            $codes = array_column($chapter['units'], 'code');
            $reached = 0;
            foreach ($states as $playerStates) {
                $reached += array_any($codes, static fn (string $code): bool => ($playerStates[$code] ?? null)?->getSeriesCount() > 0) ? 1 : 0;
            }
            $steps[] = ['label' => 'seriousGameFunnelChapter', 'params' => ['%chapter%' => $chapter['label']], 'players' => $reached];
        }
        $finished = 0;
        $codes = $manifest->unitCodes();
        foreach ($states as $playerStates) {
            $finished += [] !== $codes && array_all($codes, static fn (string $code): bool => AcquisitionRules::isLit(($playerStates[$code] ?? null)?->getBest(), $manifest->litAt())) ? 1 : 0;
        }
        $steps[] = ['label' => 'seriousGameFunnelFinished', 'params' => [], 'players' => $finished];

        $left = [];
        foreach ($manifest->units() as $unit) {
            $count = 0;
            foreach ($states as $playerStates) {
                $state = $playerStates[$unit['code']] ?? null;
                $count += null !== $state && $state->getSeriesCount() > 0 && !AcquisitionRules::isLit($state->getBest(), $manifest->litAt()) ? 1 : 0;
            }
            if ($count > 0) {
                $left[] = ['unit' => $unit['label'], 'players' => $count];
            }
        }
        usort($left, static fn (array $a, array $b): int => $b['players'] <=> $a['players']);

        return ['funnel' => $steps, 'left' => \array_slice($left, 0, 8)];
    }

    /**
     * Per ticket: success at the first try, deliveries, help, median time, failing criteria, and the
     * spread of the options each student chose first.
     *
     * @param array{tickets: array<string, TicketTally>, units: array<string, UnitTally>} $tally
     * @param list<SessionRow>                                                          $sessions
     * @param array<int, array<string, SeriousGameUnitState>>                           $states
     *
     * @return list<array<string, mixed>>
     */
    private function scenarioUnits(SeriousGame $game, array $tally, array $sessions, array $states): array
    {
        $scenario = SeriousGameScenarioPlay::scenario($game);
        $openings = [];
        foreach ($sessions as $session) {
            if (null !== $session['unit'] && SeriousGameSessionMode::Ticket->value === $session['mode']) {
                $openings[$session['unit']][$session['player']][] = $session['at'];
            }
        }

        $rows = [];
        foreach ($scenario->tickets() as $ticket) {
            $ticketTally = $tally['tickets'][$ticket->id] ?? ['players' => [], 'refused' => [], 'first' => []];
            $closed = 0;
            $firstTry = 0;
            $deliveries = [];
            $times = [];
            foreach ($ticketTally['players'] as $player => $played) {
                if (null !== ($states[$player][$ticket->id] ?? null)?->getBest()) {
                    ++$closed;
                    $firstTry += 0 === $played['errors'] ? 1 : 0;
                    $times[] = PlayStats::playSeconds([...$played['at'], ...($openings[$ticket->id][$player] ?? [])]);
                }
                if ($played['fixes'] > 0) {
                    $deliveries[] = $played['fixes'];
                }
            }

            $opened = 0;
            $helped = 0;
            foreach ($states as $playerStates) {
                $state = $playerStates[$ticket->id] ?? null;
                if (null !== $state && (null !== $state->getBest() || 'doing' === $state->getStatus()?->value)) {
                    ++$opened;
                    $helped += $state->getHints() > 0 ? 1 : 0;
                }
            }

            $questions = [];
            foreach ($ticket->steps as $step) {
                if ($step->kind->hasOptions()) {
                    $counts = array_fill(0, \count($step->options), 0);
                    foreach ($ticketTally['first'][$step->id] ?? [] as $rank => $count) {
                        $counts[$rank] = $count;
                    }
                    $questions[] = self::spread($step, $counts, $scenario->misconceptionLabel(...));
                }
            }
            $refused = $ticketTally['refused'];
            arsort($refused);

            $rows[] = [
                'code' => $ticket->id,
                'label' => $ticket->title,
                'course' => $ticket->course,
                'players' => \count($ticketTally['players']),
                'closed' => $closed,
                'firstTry' => 0 === $closed ? null : (float) $firstTry / $closed,
                'deliveries' => [] === $deliveries ? null : array_sum($deliveries) / \count($deliveries),
                'help' => 0 === $opened ? null : (float) $helped / $opened,
                'medianSeconds' => PlayStats::median($times),
                'criteria' => \array_slice($refused, 0, 3, true),
                'questions' => $questions,
            ];
        }

        return $rows;
    }

    /**
     * @param list<int>               $counts
     * @param \Closure(string): string $label
     *
     * @return array<string, mixed>
     */
    private static function spread(ScenarioStep $step, array $counts, \Closure $label): array
    {
        $total = array_sum($counts);
        $right = 0;
        foreach ($step->options as $rank => $option) {
            $right = $option['ok'] ? ($counts[$rank] ?? 0) : $right;
        }
        $options = [];
        foreach ($step->options as $rank => $option) {
            $count = $counts[$rank] ?? 0;
            $options[] = [
                'text' => $option['text'],
                'ok' => $option['ok'],
                'misconception' => null === $option['misconception'] ? null : $label($option['misconception']),
                'count' => $count,
                'share' => 0 === $total ? null : (float) $count / $total,
                // A wrong option taken more than the right one: the question or the notion is unclear.
                'overRight' => !$option['ok'] && $count > $right,
                // A wrong option nobody takes, once enough students answered, serves nothing.
                'unused' => !$option['ok'] && 0 === $count && $total >= 10,
            ];
        }

        return ['id' => $step->id, 'kind' => $step->kind->value, 'prompt' => $step->prompt, 'answered' => $total, 'options' => $options];
    }

    /**
     * Per unit of a series: the share of answers right and the typical errors.
     *
     * @param array{tickets: array<string, TicketTally>, units: array<string, UnitTally>} $tally
     *
     * @return list<array<string, mixed>>
     */
    private function seriesUnits(SeriousGame $game, array $tally): array
    {
        $manifest = SeriousGamePlay::manifest($game);
        $source = $this->play->source($game);

        $rows = [];
        foreach ($manifest->units() as $unit) {
            $unitTally = $tally['units'][$unit['code']] ?? ['players' => [], 'answers' => 0, 'ok' => 0, 'errors' => []];
            $errors = $unitTally['errors'];
            arsort($errors);
            $template = $source->current($unit['code']);
            $named = [];
            foreach (\array_slice($errors, 0, 3, true) as $id => $count) {
                $named[$template?->misconceptionLabel((string) $id) ?? (string) $id] = $count;
            }
            $rows[] = [
                'code' => $unit['code'],
                'label' => $unit['label'],
                'course' => $unit['chapter'],
                'players' => \count($unitTally['players']),
                'answers' => $unitTally['answers'],
                'success' => 0 === $unitTally['answers'] ? null : (float) $unitTally['ok'] / $unitTally['answers'],
                'errors' => $named,
            ];
        }

        return $rows;
    }

    /**
     * @param list<User>                                                                                               $students
     * @param array<int, list<int>>                                                                                    $moments
     * @param list<SessionRow> $sessions
     * @param array<int, array<string, SeriousGameUnitState>>                                                          $states
     *
     * @return list<array<string, mixed>>
     */
    private function studentRows(SeriousGame $game, array $students, array $moments, array $sessions, array $states): array
    {
        $manifest = SeriousGamePlay::manifest($game);
        $scenario = $game->isScenario() ? SeriousGameScenarioPlay::scenario($game) : null;
        $played = array_flip(array_column($sessions, 'player'));
        $rows = [];
        foreach ($students as $student) {
            $id = (int) $student->getId();
            $playerStates = $states[$id] ?? [];
            $chapter = null;
            $succeeded = 0;
            foreach ($manifest->chapters() as $c) {
                foreach ($c['units'] as $unit) {
                    $state = $playerStates[$unit['code']] ?? null;
                    if (null === $state) {
                        continue;
                    }
                    $reached = null !== $scenario ? ($state->isOnTheBoard() || null !== $state->getBest()) : $state->getSeriesCount() > 0;
                    $chapter = $reached ? $c['label'] : $chapter;
                    $succeeded += (null !== $scenario ? null !== $state->getBest() : AcquisitionRules::isLit($state->getBest(), $manifest->litAt())) ? 1 : 0;
                }
            }
            $list = $moments[$id] ?? [];
            $rows[] = [
                'student' => $student,
                'played' => isset($played[$id]),
                'lastActivity' => [] === $list ? null : (new \DateTimeImmutable('@'.max($list)))->setTimezone(new \DateTimeZone(date_default_timezone_get())),
                'seconds' => PlayStats::playSeconds($list),
                'chapter' => $chapter,
                'succeeded' => $succeeded,
            ];
        }

        return $rows;
    }

    /**
     * The students who have played the game, establishment-wide - adults left out.
     *
     * @return list<User>
     */
    private function playersOf(SeriousGame $game): array
    {
        /** @var list<SeriousGameProgress> $progress */
        $progress = $this->entityManager->createQueryBuilder()
            ->select('p', 'u')
            ->from(SeriousGameProgress::class, 'p')
            ->innerJoin('p.player', 'u')
            ->andWhere('p.game = :game')
            ->setParameter('game', $game)
            ->getQuery()
            ->getResult();

        return array_values(array_filter(array_map(static fn (SeriousGameProgress $p): User => $p->getPlayer(), $progress), static fn (User $u): bool => SeriousGameRules::canCollect($u->getRoles())));
    }

    /** @return list<User> the class's students who collect, by name */
    private static function studentsOf(Program $program): array
    {
        /** @var list<User> $students */
        $students = array_values(array_filter($program->getStudents()->toArray(), static fn (User $u): bool => SeriousGameRules::canCollect($u->getRoles())));
        usort($students, static fn (User $a, User $b): int => [mb_strtolower((string) $a->getLastname()), mb_strtolower((string) $a->getFirstname())] <=> [mb_strtolower((string) $b->getLastname()), mb_strtolower((string) $b->getFirstname())]);

        return $students;
    }

    /**
     * @param list<int> $players
     *
     * @return list<SessionRow>
     */
    private function sessions(SeriousGame $game, array $players, ?\DateTimeImmutable $from, ?\DateTimeImmutable $to): array
    {
        if ([] === $players) {
            return [];
        }
        $qb = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(s.player) AS player', 's.id', 's.mode', 's.unitCode', 's.startedAt', 's.endedAt', 's.score')
            ->from(SeriousGameSession::class, 's')
            ->andWhere('s.game = :game')
            ->andWhere('s.player IN (:players)')
            ->setParameter('game', $game)
            ->setParameter('players', $players);
        self::between($qb, 's.startedAt', $from, $to);

        /** @var list<array{player: int|string, id: int|string, mode: SeriousGameSessionMode, unitCode: ?string, startedAt: \DateTimeImmutable, endedAt: ?\DateTimeImmutable, score: int|string|null}> $rows */
        $rows = $qb->getQuery()->getArrayResult();

        return array_map(static fn (array $r): array => [
            'player' => (int) $r['player'],
            'session' => (int) $r['id'],
            'mode' => $r['mode']->value,
            'unit' => $r['unitCode'],
            'at' => $r['startedAt']->getTimestamp(),
            'endedAt' => $r['endedAt']?->getTimestamp(),
            'score' => null === $r['score'] ? null : (int) $r['score'],
        ], $rows);
    }

    /**
     * Reads the answers row by row, oldest first, into what the page shows: every answer is a
     * moment of play; for a scenario, per ticket and per player, the errors (what « premier essai »
     * reads), the deliveries, the moments, plus the criteria refused deliveries failed and the option
     * each student chose first; for a series, per unit, the players, the answers, the right ones and
     * the typical errors. A ticket replayed (PHP pas à pas) counts as play, never in a ticket's
     * analysis - like the teachers' reading, which reads mode `ticket` only.
     *
     * @param list<int>             $players
     * @param array<int, list<int>> $moments player => moments, completed here
     *
     * @return array{tickets: array<string, TicketTally>, units: array<string, UnitTally>}
     */
    private function scan(SeriousGame $game, array $players, ?\DateTimeImmutable $from, ?\DateTimeImmutable $to, array &$moments): array
    {
        $tally = ['tickets' => [], 'units' => []];
        if ([] === $players) {
            return $tally;
        }
        $scenario = $game->isScenario() ? SeriousGameScenarioPlay::scenario($game) : null;
        /** @var array<string, array<string, ?ScenarioStepKind>> $kinds ticket => step => kind, null for no such step */
        $kinds = [];

        [$where, $params, $types] = self::filter('a.answered_at', $game, $players, $from, $to);
        $result = $this->entityManager->getConnection()->executeQuery(
            'SELECT s.player_id, s.mode, a.unit_code, a.step_id, a.help, a.ok, a.misconception, a.input, a.answered_at
             FROM serious_game_answer a INNER JOIN serious_game_session s ON s.id = a.session_id
             WHERE a.answered_at IS NOT NULL AND '.$where.' ORDER BY a.answered_at ASC, a.id ASC',
            $params,
            $types,
        );
        /** @var array<string, array<int, array{errors: int, fixes: int, at: list<int>}>> $ticketPlayers */
        $ticketPlayers = [];
        /** @var array<string, array<string, int>> $refused */
        $refused = [];
        /** @var array<string, array<string, array<int, int>>> $first ticket => step => rank => students */
        $first = [];
        /** @var array<string, array<string, array<int, true>>> $seen */
        $seen = [];
        while (false !== ($row = $result->fetchAssociative())) {
            /** @var array{player_id: int|string, mode: string, unit_code: string, step_id: ?string, help: int|string, ok: int|string|null, misconception: ?string, input: ?string, answered_at: string} $row */
            $player = (int) $row['player_id'];
            $at = (int) strtotime($row['answered_at']);
            $moments[$player][] = $at;
            $unit = $row['unit_code'];
            $ok = (bool) $row['ok'];
            $input = $row['input'];

            if (null === $scenario) {
                if (SeriousGameSessionMode::Series->value !== $row['mode']) {
                    continue;
                }
                $unitTally = $tally['units'][$unit] ?? ['players' => [], 'answers' => 0, 'ok' => 0, 'errors' => []];
                $unitTally['players'][$player] = true;
                ++$unitTally['answers'];
                $unitTally['ok'] += $ok ? 1 : 0;
                if (null !== $row['misconception']) {
                    $unitTally['errors'][$row['misconception']] = ($unitTally['errors'][$row['misconception']] ?? 0) + 1;
                }
                $tally['units'][$unit] = $unitTally;
                continue;
            }
            if (SeriousGameSessionMode::Ticket->value !== $row['mode']) {
                continue;
            }

            $played = $ticketPlayers[$unit][$player] ?? ['errors' => 0, 'fixes' => 0, 'at' => []];
            $played['at'][] = $at;
            // A guided question is never an error of the ticket (ScenarioRules::errors()).
            if (!(bool) $row['help']) {
                $stepId = $row['step_id'];
                $key = $stepId ?? '';
                if (!\array_key_exists($key, $kinds[$unit] ?? [])) {
                    $kinds[$unit][$key] = $scenario->ticket($unit)?->step($stepId)?->kind;
                }
                $kind = $kinds[$unit][$key] ?? ScenarioStepKind::Choice;
                if (!$ok && ScenarioStepKind::Password !== $kind) {
                    ++$played['errors'];
                }
                if (ScenarioStepKind::Fix === $kind) {
                    ++$played['fixes'];
                    foreach ($ok ? [] : PlayStats::criteria([$input]) as $criterion => $count) {
                        $refused[$unit][$criterion] = ($refused[$unit][$criterion] ?? 0) + $count;
                    }
                }
                // The option each student chose first (PlayStats::firstChoices(), one answer at a time).
                if (null !== $stepId && $kind->hasOptions() && !isset($seen[$unit][$stepId][$player]) && null !== $input && ctype_digit($input)) {
                    $seen[$unit][$stepId][$player] = true;
                    $first[$unit][$stepId][(int) $input] = ($first[$unit][$stepId][(int) $input] ?? 0) + 1;
                }
            }
            $ticketPlayers[$unit][$player] = $played;
        }
        foreach ($ticketPlayers as $unit => $playersOfTicket) {
            $tally['tickets'][$unit] = ['players' => $playersOfTicket, 'refused' => $refused[$unit] ?? [], 'first' => $first[$unit] ?? []];
        }

        return $tally;
    }

    /**
     * A school year in three figures, counted by the database.
     *
     * @param list<int> $players
     *
     * @return array{players: int, sessions: int, answers: int}
     */
    private function counts(SeriousGame $game, array $players, ?\DateTimeImmutable $from, ?\DateTimeImmutable $to): array
    {
        if ([] === $players) {
            return ['players' => 0, 'sessions' => 0, 'answers' => 0];
        }
        $connection = $this->entityManager->getConnection();
        [$where, $params, $types] = self::filter('s.started_at', $game, $players, $from, $to);
        $sessions = $connection->fetchAssociative('SELECT COUNT(DISTINCT s.player_id) AS players, COUNT(*) AS sessions FROM serious_game_session s WHERE '.$where, $params, $types) ?: [];
        [$where, $params, $types] = self::filter('a.answered_at', $game, $players, $from, $to);
        $answers = $connection->fetchOne('SELECT COUNT(*) FROM serious_game_answer a INNER JOIN serious_game_session s ON s.id = a.session_id WHERE a.answered_at IS NOT NULL AND '.$where, $params, $types);

        return [
            'players' => is_numeric($sessions['players'] ?? null) ? (int) $sessions['players'] : 0,
            'sessions' => is_numeric($sessions['sessions'] ?? null) ? (int) $sessions['sessions'] : 0,
            'answers' => is_numeric($answers) ? (int) $answers : 0,
        ];
    }

    /**
     * The game, the players and the window, for a raw query on `serious_game_session s`.
     *
     * @param list<int> $players
     *
     * @return array{0: string, 1: array<string, mixed>, 2: array<string, ArrayParameterType>}
     */
    private static function filter(string $field, SeriousGame $game, array $players, ?\DateTimeImmutable $from, ?\DateTimeImmutable $to): array
    {
        $where = ['s.game_id = :game', 's.player_id IN (:players)'];
        $params = ['game' => $game->getId(), 'players' => $players];
        if (null !== $from) {
            $where[] = $field.' >= :from';
            $params['from'] = $from->format('Y-m-d H:i:s');
        }
        if (null !== $to) {
            $where[] = $field.' < :to';
            $params['to'] = $to->format('Y-m-d H:i:s');
        }

        return [implode(' AND ', $where), $params, ['players' => ArrayParameterType::INTEGER]];
    }

    /**
     * Where the players stand today - progress is not dated, so it is read whole.
     *
     * @param list<int> $players
     *
     * @return array<int, array<string, SeriousGameUnitState>>
     */
    private function states(SeriousGame $game, array $players): array
    {
        if ([] === $players) {
            return [];
        }
        /** @var list<SeriousGameUnitState> $states */
        $states = $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(SeriousGameUnitState::class, 's')
            ->andWhere('s.game = :game')
            ->andWhere('s.player IN (:players)')
            ->setParameter('game', $game)
            ->setParameter('players', $players)
            ->getQuery()
            ->getResult();

        $out = [];
        foreach ($states as $state) {
            $out[(int) $state->getPlayer()->getId()][$state->getUnitCode()] = $state;
        }

        return $out;
    }

    private static function between(\Doctrine\ORM\QueryBuilder $qb, string $field, ?\DateTimeImmutable $from, ?\DateTimeImmutable $to): void
    {
        if (null !== $from) {
            $qb->andWhere($field.' >= :from')->setParameter('from', $from);
        }
        if (null !== $to) {
            $qb->andWhere($field.' < :to')->setParameter('to', $to);
        }
    }

    /** @return array{0: ?\DateTimeImmutable, 1: ?\DateTimeImmutable} a school year's first day and the day after its last */
    private static function window(?SchoolYear $year): array
    {
        $start = $year?->getStartDate();
        $end = $year?->getEndDate();

        return [$start?->setTime(0, 0), $end?->setTime(0, 0)->modify('+1 day')];
    }
}
