<?php

declare(strict_types=1);

namespace App\Controller\SeriousGame;

use App\Attribute\RequiresFeature;
use App\Entity\Program;
use App\Entity\SeriousGameAnswer;
use App\Entity\User;
use App\Enum\Feature;
use App\Repository\ProgramRepository;
use App\Repository\SeriousGameRepository;
use App\Security\StructureAccessChecker;
use App\Security\Voter\SeriousGameVoter;
use App\SeriousGame\SeriousGameAggregates;
use App\SeriousGame\SeriousGameClassReading;
use App\SeriousGame\SeriousGamePlayerPage;
use App\SeriousGame\SeriousGameScenarioReading;
use App\SeriousGame\SeriousGameStudentReading;
use App\Service\QueryValue;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The reading of the results (design/validated/serious-games.md §3.2, §8,
 * design/conception_serious_games/suivi.html):
 *
 * - a teacher reads the classes they teach, in every game - even one not lit for them - and every
 *   student of those classes, their whole history included;
 * - an administrator reads every class and every student;
 * - staff and staff-lead read figures without names;
 * - a tutor or an external account reads nothing.
 *
 * Nothing here plays and nothing is sent to a student: no work, no reminder, no mark.
 */
#[RequiresFeature(Feature::SeriousGames)]
class ResultsController extends AbstractController
{
    use SeriousGameControllerTrait;

    /**
     * Two readings on one screen: the games over the classes read (one line each, the games nobody
     * played folded into one sentence), then the classes - every game a class played as a chip, or
     * one game's figures per class once a game is chosen. Classes where nobody played are folded
     * away unless asked for: an administrator reads every class of the establishment.
     */
    #[Route(path: '/serious-games/results', name: 'app_serious_games_results', methods: ['GET'])]
    public function index(Request $request, SeriousGameRepository $games, ProgramRepository $programs, StructureAccessChecker $structureAccess, SeriousGameAggregates $aggregates): Response
    {
        $user = $this->currentPlayer();
        $admin = $this->isGranted('ROLE_ADMIN');
        $teacher = $this->isGranted('ROLE_TEACHER');
        $readsAggregates = $this->isGranted(SeriousGameVoter::READ_AGGREGATE);
        if (!$teacher && !$admin && !$readsAggregates) {
            throw $this->createNotFoundException();
        }

        $all = array_values(array_filter($programs->findAllActiveWithStudents(), $structureAccess->matchesTestMode(...)));
        $own = $teacher ? $programs->findAllForTeacher($user) : [];
        // Figures without names for staff over every class; the class map for the classes one reads.
        $classes = $admin || $readsAggregates ? $all : $own;
        usort($classes, static fn (Program $a, Program $b): int => strnatcasecmp((string) $a->getShortName(), (string) $b->getShortName()));
        $linkable = array_map(static fn (Program $p): int => (int) $p->getId(), $admin ? $all : $own);

        $allGames = $games->findAllOrdered();
        $overview = $aggregates->overview($allGames, $classes);
        $slug = QueryValue::trimmed($request, 'game');
        $game = array_values(array_filter($allGames, static fn ($g): bool => $g->getSlug() === $slug))[0] ?? null;

        $played = array_values(array_filter($allGames, static fn ($g): bool => $overview['games'][(int) $g->getId()]['players'] > 0));
        usort($played, static fn ($a, $b): int => $overview['games'][(int) $b->getId()]['players'] <=> $overview['games'][(int) $a->getId()]['players']);
        $unplayed = array_values(array_filter($allGames, static fn ($g): bool => 0 === $overview['games'][(int) $g->getId()]['players']));

        $rows = [];
        $hidden = 0;
        $showAll = QueryValue::bool($request, 'all');
        foreach ($classes as $program) {
            $cells = $overview['cells'][(int) $program->getId()] ?? [];
            $active = null === $game
                ? array_any($cells, static fn (array $c): bool => $c['players'] > 0)
                : ($cells[(int) $game->getId()]['players'] ?? 0) > 0;
            if (!$active && !$showAll) {
                ++$hidden;
                continue;
            }
            $rows[] = ['program' => $program, 'cells' => $cells, 'linkable' => \in_array((int) $program->getId(), $linkable, true)];
        }

        return $this->render('serious_game/results/index.html.twig', [
            'games' => $allGames,
            'played' => $played,
            'unplayed' => $unplayed,
            'totals' => $overview['games'],
            'game' => $game,
            'rows' => $rows,
            'classCount' => \count($classes),
            'hidden' => $hidden,
            'showAll' => $showAll,
            'admin' => $admin,
        ]);
    }

    #[Route(path: '/serious-games/results/{program}/{slug}', name: 'app_serious_games_results_class', requirements: ['program' => '\d+'], methods: ['GET'])]
    public function class(Request $request, Program $program, string $slug, SeriousGameRepository $games, SeriousGameClassReading $reading, SeriousGameScenarioReading $scenarioReading): Response
    {
        $game = $games->findOneBySlug($slug);
        if (null === $game || !$this->isGranted(SeriousGameVoter::READ_CLASS, $program)) {
            throw $this->createNotFoundException();
        }

        $filter = QueryValue::string($request, 'students');
        $order = 'activity' === QueryValue::string($request, 'order') ? 'activity' : 'name';

        if ($game->isScenario()) {
            return $this->render('serious_game/results/scenario_class.html.twig', [
                'program' => $program,
                'game' => $game,
                'reading' => $scenarioReading->forClass($program, $game),
                'act' => QueryValue::int($request, 'act', 0),
                'filter' => \in_array($filter, ['blocked', 'help', 'inactive'], true) ? $filter : 'all',
                'order' => $order,
            ]);
        }

        return $this->render('serious_game/results/class.html.twig', [
            'program' => $program,
            'game' => $game,
            'reading' => $reading->forClass($program, $game),
            'chapter' => QueryValue::string($request, 'chapter'),
            'filter' => \in_array($filter, ['dim', 'inactive'], true) ? $filter : 'all',
            'order' => $order,
        ]);
    }

    /**
     * « Notions à reprendre » of a scenario (design/validated/serious-games-neko-con.md §5): per
     * course revised, the share of tickets resolved without help and the misconceptions the class
     * holds - the page of the revision in class.
     */
    #[Route(path: '/serious-games/results/{program}/{slug}/notions', name: 'app_serious_games_results_notions', requirements: ['program' => '\d+'], methods: ['GET'])]
    public function notions(Program $program, string $slug, SeriousGameRepository $games, SeriousGameScenarioReading $scenarioReading): Response
    {
        $game = $games->findOneBySlug($slug);
        if (null === $game || !$game->isScenario() || !$this->isGranted(SeriousGameVoter::READ_CLASS, $program)) {
            throw $this->createNotFoundException();
        }

        return $this->render('serious_game/results/notions.html.twig', [
            'program' => $program,
            'game' => $game,
            'notions' => $scenarioReading->notions($program, $game),
        ]);
    }

    #[Route(path: '/serious-games/results/student/{user}', name: 'app_serious_games_results_student', requirements: ['user' => '\d+'], methods: ['GET'])]
    public function student(User $user, SeriousGamePlayerPage $page, SeriousGameStudentReading $reading, SeriousGameScenarioReading $scenarioReading, SeriousGameRepository $games): Response
    {
        if (!$this->isGranted(SeriousGameVoter::READ_STUDENT, $user) || $user === $this->getUser()) {
            throw $this->createNotFoundException();
        }

        return $this->render('serious_game/results/student.html.twig', $page->build($user, false) + [
            'details' => array_map(static fn ($game): array => $game->isScenario() ? $scenarioReading->forStudent($user, $game) : $reading->forStudent($user, $game), $games->findAllOrdered()),
        ]);
    }

    #[Route(path: '/serious-games/results/student/{user}/answers/{answer}', name: 'app_serious_games_results_replay', requirements: ['user' => '\d+', 'answer' => '\d+'], methods: ['GET'])]
    public function replay(User $user, SeriousGameAnswer $answer, SeriousGameStudentReading $reading): Response
    {
        // A scenario's step is not a generated question: there is nothing to replay.
        if (!$this->isGranted(SeriousGameVoter::READ_STUDENT, $user) || $answer->getSession()->getPlayer() !== $user || $answer->getSession()->getGame()->isScenario()) {
            throw $this->createNotFoundException();
        }

        return $this->render('serious_game/results/replay.html.twig', ['player' => $user] + $reading->replay($answer));
    }
}
