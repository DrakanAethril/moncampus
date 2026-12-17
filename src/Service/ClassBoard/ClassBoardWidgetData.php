<?php

declare(strict_types=1);

namespace App\Service\ClassBoard;

use App\Entity\Assignment;
use App\Entity\ClassBoard;
use App\Entity\FileLibraryNode;
use App\Entity\GroupBatch;
use App\Entity\LessonSession;
use App\Entity\Option;
use App\Entity\Program;
use App\Entity\RandomDraw;
use App\Entity\SeanceTemplate;
use App\Entity\User;
use App\Enum\ClassBoardWidgetType;
use App\Enum\Feature;
use App\Repository\AssignmentRepository;
use App\Repository\FileLibraryNodeRepository;
use App\Repository\GroupBatchRepository;
use App\Repository\LessonSessionRepository;
use App\Repository\ProgramStudentOptionRepository;
use App\Repository\RandomDrawRepository;
use App\Repository\SeanceInstanceRepository;
use App\Repository\SequenceTemplateRepository;
use App\Security\FeatureAccess;
use App\Security\LessonLogEditors;
use App\Security\ProgramTimetableAccess;
use App\Security\StructureAccessChecker;
use App\Service\FileUploadService;
use App\Service\HtmlPlainText;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What the board reads from the platform (design/validated/tableau-virtuel.md, §6): one method per
 * widget that reads something, each applying the access rules of the screen the data comes from.
 *
 * **Everything is read for $viewer, the signed-in person looking at the board** - its owner, or a
 * colleague it is shared with: their class, their slot of the day, the work they gave, their own
 * library in the settings. The one thing that is not theirs is what somebody else who works on the
 * board *placed* on it, which ClassBoardSources lets everybody on the board read.
 *
 * Every answer carries a `state`, and the partials draw the four that are not « ok » the same way:
 * - `no_class`: the board is linked to no class;
 * - `not_teaching`: it is, but the viewer does not teach there - asked again at every opening, so a
 *   board outlives the timetable that made it without showing a class one has left, and a board
 *   shared with a colleague shows them no class but their own;
 * - `source_missing`: the saved draw, lot… it points at is gone or no longer readable - never a
 *   500, the widget offers to choose another;
 * - `ok`.
 *
 * Read-only, every one of them. The board writes nothing the students see elsewhere; the one write
 * outside it - a saved draw's history - goes through the random draw tool's own routes.
 */
final class ClassBoardWidgetData
{
    public const string OK = 'ok';
    public const string NO_CLASS = 'no_class';
    public const string NOT_TEACHING = 'not_teaching';
    public const string SOURCE_MISSING = 'source_missing';

    private const array IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'];
    private const array VIDEO_EXTENSIONS = ['mp4', 'webm', 'mov', 'm4v'];

    public function __construct(
        private readonly StructureAccessChecker $accessChecker,
        private readonly RandomDrawRepository $randomDrawRepository,
        private readonly GroupBatchRepository $groupBatchRepository,
        private readonly ProgramStudentOptionRepository $studentOptionRepository,
        private readonly LessonSessionRepository $lessonSessionRepository,
        private readonly SeanceInstanceRepository $seanceInstanceRepository,
        private readonly SequenceTemplateRepository $sequenceTemplateRepository,
        private readonly AssignmentRepository $assignmentRepository,
        private readonly FileLibraryNodeRepository $fileLibraryNodeRepository,
        private readonly LessonLogEditors $lessonLogEditors,
        private readonly ProgramTimetableAccess $timetableAccess,
        private readonly FeatureAccess $featureAccess,
        private readonly FileUploadService $fileUploadService,
        private readonly HtmlPlainText $plainText,
        private readonly VideoEmbed $videoEmbed,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
        private readonly ClassBoardLiveData $liveData,
        private readonly ClassBoardFeedbacks $feedbacks,
        private readonly ClassBoardSources $sources,
    ) {
    }

    /**
     * The view data of one stored widget.
     *
     * @param array<string, mixed> $widget
     *
     * @return array<string, mixed>
     */
    public function forWidget(ClassBoard $board, array $widget, User $viewer): array
    {
        $type = ClassBoardWidgetType::tryFrom(\is_string($widget['type'] ?? null) ? $widget['type'] : '');
        $config = \is_array($widget['config'] ?? null) ? $widget['config'] : [];

        if (null === $type) {
            return ['state' => self::SOURCE_MISSING];
        }

        if ($type->readsClass()) {
            $state = $this->classState($board);
            if (self::OK !== $state) {
                return ['state' => $state];
            }
        }

        return match ($type) {
            ClassBoardWidgetType::RandomDraw => $this->randomDraw($board, $config, $viewer),
            ClassBoardWidgetType::Groups => $this->groups($board, $config, $viewer),
            ClassBoardWidgetType::TeamCounter => $this->teamCounter($board, $config, $viewer),
            ClassBoardWidgetType::Session => $this->session($board, $viewer),
            ClassBoardWidgetType::SessionPlan => $this->sessionPlan($board, $config, $viewer),
            ClassBoardWidgetType::Work => $this->work($board, $config, $viewer),
            ClassBoardWidgetType::Media => $this->media($board, $config, $viewer),
            ClassBoardWidgetType::Video => $this->video($board, $config, $viewer),
            ClassBoardWidgetType::QuizLive => $this->liveData->quizLive($board, $viewer),
            ClassBoardWidgetType::WordCloud => $this->liveData->wordCloud($board, $config),
            ClassBoardWidgetType::Feedback => $this->feedbacks->forBoard($board, $config, false, $viewer),
            ClassBoardWidgetType::ClassFeedback => $this->feedbacks->forBoard($board, $config, true, $viewer),
            default => ['state' => self::OK],
        };
    }

    /**
     * Whether the board's class may be read today by the signed-in person.
     */
    public function classState(ClassBoard $board): string
    {
        $program = $board->getProgram();
        if (null === $program) {
            return self::NO_CLASS;
        }

        return $this->accessChecker->isProgramTeacher($program) ? self::OK : self::NOT_TEACHING;
    }

    /**
     * The random draw tool's own list, filter and replacement rule. Linked to a saved draw, the
     * draw's state wins over the widget's: the tool and the board show the same history.
     *
     * A colleague's saved draw is not the viewer's to write into: they draw with its settings, and
     * their draw is kept nowhere.
     *
     * @param array<array-key, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function randomDraw(ClassBoard $board, array $config, User $viewer): array
    {
        $program = $this->program($board);
        $students = $this->roster($program);
        $rosterIds = array_column($students, 'id');

        $choices = $this->drawChoices($this->randomDrawRepository->findAllForTeacherAndProgram($viewer, $program));
        $drawId = \is_int($config['drawId'] ?? null) ? $config['drawId'] : null;
        $draw = null;
        $colleaguesDraw = null;
        if (null !== $drawId) {
            $draw = $this->randomDrawRepository->findOneForTeacherAndProgram($drawId, $viewer, $program);
            $colleaguesDraw = null === $draw ? $this->sources->colleaguesDraw($board, $drawId) : null;
            if (null === $draw && null === $colleaguesDraw) {
                return ['state' => self::SOURCE_MISSING, 'draws' => $choices];
            }
            if (null !== $colleaguesDraw) {
                $choices[] = ['id' => $drawId, 'name' => $colleaguesDraw->getName()];
            }
        }
        $settings = $draw ?? $colleaguesDraw;

        $optionId = $settings?->getOption()?->getId() ?? (\is_int($config['optionId'] ?? null) ? $config['optionId'] : null);
        $options = array_values(array_map(
            static fn (Option $option): array => ['id' => (int) $option->getId(), 'label' => $option->getShortName()],
            $program->getOptions()->toArray(),
        ));
        if (null !== $optionId && !\in_array($optionId, array_column($options, 'id'), true)) {
            $optionId = null;
        }

        return [
            'state' => self::OK,
            'program' => $program,
            'students' => $students,
            'options' => $options,
            'draws' => $choices,
            'draw' => null === $draw ? null : [
                'id' => $draw->getId(),
                'name' => $draw->getName(),
                'drawnIds' => array_values(array_filter(
                    $draw->getDrawnStudentIds(),
                    static fn (int $id): bool => \in_array($id, $rosterIds, true),
                )),
            ],
            'colleaguesDraw' => null === $colleaguesDraw ? null : [
                'name' => $colleaguesDraw->getName(),
                'teacher' => $colleaguesDraw->getTeacher()->getDisplayName() ?? $colleaguesDraw->getTeacher()->getUsername(),
            ],
            'optionId' => $optionId,
            'allowRepeat' => $settings?->isAllowRepeat() ?? (true === ($config['allowRepeat'] ?? false)),
        ];
    }

    /**
     * What « Création de groupes » works from - the class list and its options - so the widget draws
     * groups with the tool's own panel. A saved lot - one's own, one a colleague shared, or the one
     * placed on the board - is
     * only what the widget opens on: it is read, never changed, and nothing drawn here is saved.
     *
     * @param array<array-key, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function groups(ClassBoard $board, array $config, User $viewer): array
    {
        $program = $this->program($board);
        $batchId = \is_int($config['batchId'] ?? null) ? $config['batchId'] : null;
        $lots = $this->readableLots($board, $batchId, $viewer, $program);

        $lot = null === $batchId ? null : ($lots[$batchId] ?? null);
        if (null !== $batchId && null === $lot) {
            return ['state' => self::SOURCE_MISSING, 'lots' => $this->lotChoices($lots)];
        }

        $students = $this->roster($program);

        return [
            'state' => self::OK,
            'program' => $program,
            'students' => $students,
            'options' => array_values(array_map(
                static fn (Option $option): array => ['id' => (int) $option->getId(), 'shortName' => $option->getShortName(), 'color' => $option->getColor()],
                $program->getOptions()->toArray(),
            )),
            'lots' => $this->lotChoices($lots),
            'lot' => null === $lot ? null : $this->lotMembers($lot, $students),
        ];
    }

    /**
     * The counter needs no class: its teams can be typed by hand. A lot of groups is only offered,
     * and only read, when the board's class may be read.
     *
     * @param array<array-key, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function teamCounter(ClassBoard $board, array $config, User $viewer): array
    {
        $teams = \is_array($config['teams'] ?? null) ? $config['teams'] : [];
        if (self::OK !== $this->classState($board)) {
            return ['state' => self::OK, 'lots' => [], 'lot' => null, 'teams' => $teams];
        }

        $program = $this->program($board);
        $batchId = \is_int($config['batchId'] ?? null) ? $config['batchId'] : null;
        $lots = $this->readableLots($board, $batchId, $viewer, $program);
        $lot = null !== $batchId && isset($lots[$batchId]) ? $this->lotView($lots[$batchId], $program) : null;

        return ['state' => self::OK, 'lots' => $this->lotChoices($lots), 'lot' => $lot, 'teams' => $teams];
    }

    /**
     * Today's slots of the class whose teacher - or co-animator - is the viewer, the rule of
     * the cahier de texte (LessonLogEditors), and only when the class's timetable may be read
     * (ProgramTimetableAccess: the feature, the formation's setting, its visibility).
     *
     * @return list<LessonSession>
     */
    private function todaySlots(ClassBoard $board, User $viewer): array
    {
        $program = $board->getProgram();
        if (null === $program || !$this->timetableAccess->isVisible($program)) {
            return [];
        }

        $today = $this->clock->now()->setTime(0, 0);

        return array_values(array_filter(
            $this->timetableAccess->filterSessions($this->lessonSessionRepository->findForProgramBetween($program, $today, $today)),
            fn (LessonSession $slot): bool => $this->lessonLogEditors->mayEdit($slot, $viewer),
        ));
    }

    /**
     * « Séance du jour »: the slot under way, else the next one; every other slot of the day can
     * be shown instead. Of the library séance placed on it, its title, its sequence and its
     * objectives - nothing else of the sheet (§1.10).
     *
     * @return array<string, mixed>
     */
    private function session(ClassBoard $board, User $viewer): array
    {
        $slots = $this->todaySlots($board, $viewer);
        $current = TodaySlots::current($slots, $this->clock->now());

        $views = [];
        foreach ($slots as $slot) {
            $seance = $this->seanceInstanceRepository->findOneByLessonSession($slot);
            $start = TodaySlots::start($slot);
            $end = TodaySlots::end($slot);
            $topic = $slot->getTopic()?->getName() ?? $slot->getDisplayName();
            $views[] = [
                'key' => (string) $slot->getId(),
                'label' => \sprintf('%s – %s · %s', $start?->format('H:i'), $end?->format('H:i'), $seance?->getTitre() ?? $topic),
                'when' => \sprintf('%s · %s – %s', $this->dayLabel($start), $start?->format('H:i'), $end?->format('H:i')),
                'room' => $slot->getClassRoom()?->getName(),
                'topic' => $topic,
                'title' => $seance?->getTitre(),
                'sequence' => $seance?->getSequenceInstance()?->getTitre(),
                'objectives' => $this->lines($seance?->getObjectifs()),
            ];
        }

        return ['state' => self::OK, 'slots' => $views, 'current' => null === $current ? null : (string) $current->getId()];
    }

    /**
     * « Déroulé de séance »: the phases, NAME AND DURATION ONLY - never `enseignant`,
     * `difficultes`, `moyensSupports` or `contenu`. From the séance placed on today's slot, from a
     * séance of the library the viewer may read or somebody placed on the board, or typed by hand
     * into the widget.
     *
     * @param array<array-key, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function sessionPlan(ClassBoard $board, array $config, User $viewer): array
    {
        $source = \is_string($config['source'] ?? null) ? $config['source'] : 'session';
        $view = ['state' => self::OK, 'manual' => false, 'phases' => [], 'seances' => [], 'sourceLabel' => '', 'emptyMessage' => ''];

        if ('manual' === $source) {
            return [
                'manual' => true,
                'sourceLabel' => $this->translator->trans('classBoardPlanManualLabel'),
                'emptyMessage' => $this->translator->trans('classBoardPlanManualEmptyMessage'),
            ] + $view;
        }

        if ('library' === $source) {
            $view['seances'] = $this->librarySeances($viewer);
            $view['emptyMessage'] = $this->translator->trans('classBoardPlanChooseSeanceMessage');
            $seanceId = \is_int($config['seanceId'] ?? null) ? $config['seanceId'] : null;
            if (null === $seanceId) {
                return $view;
            }
            $seance = $this->sources->seance($board, $seanceId);
            if (null === $seance) {
                return ['state' => self::SOURCE_MISSING] + $view;
            }
            $view['seances'] = $this->withPlaced($view['seances'], $seanceId, $this->seanceLabel($seance));
            $phases = [];
            foreach ($seance->getSeancePhaseTemplates() as $phase) {
                $phases[] = ['name' => (string) $phase->getNom(), 'minutes' => TodaySlots::phaseMinutes($phase->getDuree())];
            }

            return [
                'phases' => $phases,
                'sourceLabel' => $this->translator->trans('classBoardPlanLibraryLabel', ['%seance%' => (string) $seance->getTitre()]),
            ] + $view;
        }

        $slot = TodaySlots::current($this->todaySlots($board, $viewer), $this->clock->now());
        $seance = null === $slot ? null : $this->seanceInstanceRepository->findOneByLessonSession($slot);
        if (null === $slot || null === $seance) {
            return [
                'emptyMessage' => $this->translator->trans(null === $slot ? 'classBoardSessionNoSlotMessage' : 'classBoardPlanNoSeanceMessage'),
            ] + $view;
        }

        $phases = [];
        foreach ($seance->getSeancePhaseInstances() as $phase) {
            $phases[] = ['name' => (string) $phase->getNom(), 'minutes' => TodaySlots::phaseMinutes($phase->getDuree())];
        }

        return [
            'phases' => $phases,
            'sourceLabel' => $this->translator->trans('classBoardPlanSessionLabel', [
                '%seance%' => (string) $seance->getTitre(),
                '%planned%' => array_sum(array_column($phases, 'minutes')),
                '%slot%' => TodaySlots::minutes($slot),
            ]),
            'emptyMessage' => $this->translator->trans('classBoardPlanNoPhaseMessage'),
        ] + $view;
    }

    /**
     * « Travail à faire »: only what the viewer gave this class themself, already visible to
     * the students and still to come - one line per work, at its next deadline. Never a state per
     * student.
     *
     * @param array<array-key, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function work(ClassBoard $board, array $config, User $viewer): array
    {
        $now = $this->clock->now();
        $today = $now->setTime(0, 0);
        $rows = \is_int($config['rows'] ?? null) ? $config['rows'] : 5;

        $items = [];
        foreach ($this->assignmentRepository->findForPrograms([$this->program($board)], $viewer) as $assignment) {
            if ($assignment->getCreatedBy() !== $viewer || $assignment->isDeleted() || !$assignment->isVisibleFor($now)) {
                continue;
            }
            $due = $this->nextDueDate($assignment, $today);
            if (null === $due) {
                continue;
            }
            $items[] = [
                'title' => (string) $assignment->getTitle(),
                'nature' => $this->translator->trans($assignment->getNature()->labelKey()),
                'due' => $due,
            ];
        }
        usort($items, static fn (array $a, array $b): int => $a['due'] <=> $b['due']);

        return ['state' => self::OK, 'items' => array_map(
            fn (array $item): array => $item + ['dueLabel' => $this->formatDate($item['due'], 'EEE d MMM')],
            \array_slice($items, 0, $rows),
        )];
    }

    /**
     * « Image / PDF »: a file of the viewer's library or one placed on the board, its address signed at
     * this opening.
     *
     * @param array<array-key, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function media(ClassBoard $board, array $config, User $viewer): array
    {
        $files = $this->libraryFiles($viewer, [...self::IMAGE_EXTENSIONS, 'pdf']);
        $fileId = \is_int($config['fileId'] ?? null) ? $config['fileId'] : null;
        if (null === $fileId) {
            return ['state' => self::OK, 'files' => $files, 'file' => null];
        }

        $node = $this->sources->file($board, $fileId);
        $key = $node?->getStorageKey();
        if (null === $node || null === $key || !\in_array($node->getExtension(), [...self::IMAGE_EXTENSIONS, 'pdf'], true)) {
            return ['state' => self::SOURCE_MISSING, 'files' => $files];
        }

        return [
            'state' => self::OK,
            'files' => $this->withPlaced($files, $fileId, $node->getName()),
            'file' => [
                'name' => $node->getName(),
                'kind' => 'pdf' === $node->getExtension() ? 'pdf' : 'image',
                'url' => $this->fileUploadService->downloadUrl($key, $node->getName(), FileUploadService::PLAYBACK_LIFETIME),
            ],
        ];
    }

    /**
     * « Vidéo »: an address of the teacher's choice - no list of domains (§1.6) - or a video of their
     * library, played inline like « Visionner ».
     *
     * @param array<array-key, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function video(ClassBoard $board, array $config, User $viewer): array
    {
        $files = $this->libraryFiles($viewer, self::VIDEO_EXTENSIONS);

        $fileId = \is_int($config['fileId'] ?? null) ? $config['fileId'] : null;
        if (null !== $fileId) {
            $node = $this->sources->file($board, $fileId);
            $key = $node?->getStorageKey();
            if (null !== $node && null !== $key && $node->isVideo()) {
                return [
                    'state' => self::OK,
                    'files' => $this->withPlaced($files, $fileId, $node->getName()),
                    'embed' => ['kind' => VideoEmbed::FILE, 'src' => $this->fileUploadService->playbackUrl($key, $node->getName()), 'url' => null],
                ];
            }
            // With no library to choose another from, the settings have no file field to empty: the
            // address is then what the widget shows.
            if ([] !== $files) {
                return ['state' => self::SOURCE_MISSING, 'files' => $files];
            }
        }

        $url = \is_string($config['url'] ?? null) ? $config['url'] : '';

        return ['state' => self::OK, 'files' => $files, 'embed' => '' === $url ? null : $this->videoEmbed->resolve($url)];
    }

    private function nextDueDate(Assignment $assignment, \DateTimeImmutable $today): ?\DateTimeImmutable
    {
        $dates = [$assignment->getDueDate()];
        foreach ($assignment->getExpectedProductions() as $production) {
            $dates[] = $production->getEffectiveDueDate();
        }

        $next = null;
        foreach ($dates as $date) {
            if (null !== $date && $date >= $today && (null === $next || $date < $next)) {
                $next = $date;
            }
        }

        return $next;
    }

    /**
     * The séances of the viewer's library, labelled « Séquence › Séance ».
     *
     * @return list<array{id: int, label: string}>
     */
    private function librarySeances(User $viewer): array
    {
        $choices = [];
        foreach ($this->sequenceTemplateRepository->findForTeacher($viewer) as $sequence) {
            foreach ($sequence->getSeanceTemplates() as $seance) {
                $choices[] = ['id' => (int) $seance->getId(), 'label' => $this->seanceLabel($seance)];
            }
        }

        return $choices;
    }

    private function seanceLabel(SeanceTemplate $seance): string
    {
        return \sprintf('%s › %s', $seance->getSequenceTemplate()?->getTitre(), $seance->getTitre());
    }

    /**
     * The viewer's own choices, and what is already there when it is somebody else's: without it the
     * settings would say « — Choisir — » over a widget that shows something.
     *
     * @param list<array{id: int, label: string}> $choices
     *
     * @return list<array{id: int, label: string}>
     */
    private function withPlaced(array $choices, int $id, string $label): array
    {
        return \in_array($id, array_column($choices, 'id'), true) ? $choices : [['id' => $id, 'label' => $label], ...$choices];
    }

    /**
     * @param list<string> $extensions
     *
     * @return list<array{id: int, label: string}>
     */
    private function libraryFiles(User $viewer, array $extensions): array
    {
        if (!$this->featureAccess->isEnabled(Feature::FileLibrary, $viewer)) {
            return [];
        }

        return array_map(
            static fn (FileLibraryNode $node): array => ['id' => (int) $node->getId(), 'label' => $node->getName()],
            $this->fileLibraryNodeRepository->findFilesWithExtensions($viewer, $extensions),
        );
    }

    /**
     * Objectives are free text that may hold HTML: one line per objective, list markers dropped.
     *
     * @return list<string>
     */
    private function lines(?string $text): array
    {
        $plain = $this->plainText->linesFromHtml($text) ?? '';
        $lines = [];
        foreach (preg_split('/\R/u', $plain) ?: [] as $line) {
            $line = trim((string) preg_replace('/^\s*(?:[-*•–]|\d+[.)])\s*/u', '', $line));
            if ('' !== $line) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    private function formatDate(\DateTimeImmutable $date, string $pattern): string
    {
        return (string) (new \IntlDateFormatter($this->translator->getLocale(), \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, null, null, $pattern))->format($date);
    }

    private function dayLabel(?\DateTimeImmutable $day): string
    {
        if (null === $day) {
            return '';
        }
        $label = $this->formatDate($day, 'EEEE d MMMM');
        if (str_starts_with($this->translator->getLocale(), 'fr') && 1 === (int) $day->format('j')) {
            $label = (string) preg_replace('/ 1 /u', ' 1er ', $label, 1);
        }

        return mb_strtoupper(mb_substr($label, 0, 1)).mb_substr($label, 1);
    }

    private function program(ClassBoard $board): Program
    {
        $program = $board->getProgram();
        \assert(null !== $program);

        return $program;
    }

    /**
     * The class list as the random draw tool builds it: full name, short name, options.
     *
     * @return list<array{id: int, name: string, shortName: string, optionIds: list<int>}>
     */
    private function roster(Program $program): array
    {
        $optionsByStudentId = $this->studentOptionRepository->findOptionsByStudentForProgram($program);

        $students = array_map(
            static fn (User $student): array => [
                'id' => (int) $student->getId(),
                'name' => $student->getDisplayName() ?? $student->getUsername(),
                'shortName' => $student->getShortDisplayName() ?? $student->getUsername(),
                'optionIds' => array_map(
                    static fn (Option $option): int => (int) $option->getId(),
                    $optionsByStudentId[$student->getId()] ?? [],
                ),
            ],
            $program->getStudents()->toArray(),
        );
        usort($students, static fn (array $a, array $b): int => strcoll($a['name'], $b['name']));

        return $students;
    }

    /**
     * @param list<RandomDraw> $draws
     *
     * @return list<array{id: int, name: string}>
     */
    private function drawChoices(array $draws): array
    {
        return array_map(
            static fn (RandomDraw $draw): array => ['id' => (int) $draw->getId(), 'name' => $draw->getName()],
            $draws,
        );
    }

    /**
     * @return array<int, GroupBatch>
     */
    private function readableLots(ClassBoard $board, ?int $placedId, User $viewer, Program $program): array
    {
        $lots = [];
        foreach ([
            ...$this->groupBatchRepository->findAllForTeacherAndProgram($viewer, $program),
            ...$this->groupBatchRepository->findAllSharedWithTeacherForProgram($viewer, $program),
        ] as $lot) {
            $lots[(int) $lot->getId()] = $lot;
        }
        if (null !== $placedId && !isset($lots[$placedId])) {
            $placed = $this->sources->lot($board, $placedId, $viewer);
            if (null !== $placed) {
                $lots[$placedId] = $placed;
            }
        }

        return $lots;
    }

    /**
     * @param array<int, GroupBatch> $lots
     *
     * @return list<array{id: int, name: string}>
     */
    private function lotChoices(array $lots): array
    {
        return array_values(array_map(
            static fn (GroupBatch $lot): array => ['id' => (int) $lot->getId(), 'name' => $lot->getName()],
            $lots,
        ));
    }

    /**
     * A lot as the group creation tool loads one: each member with what the class list says of them
     * today, a student who has left dropped.
     *
     * @param list<array{id: int, name: string, shortName: string, optionIds: list<int>}> $roster
     *
     * @return array{id: int, name: string, groups: list<list<array{id: int, name: string, shortName: string, optionIds: list<int>}>>}
     */
    private function lotMembers(GroupBatch $lot, array $roster): array
    {
        $byId = array_column($roster, null, 'id');

        return [
            'id' => (int) $lot->getId(),
            'name' => $lot->getName(),
            'groups' => array_map(
                static fn (array $ids): array => array_values(array_filter(array_map(
                    static fn (int $id): ?array => $byId[$id] ?? null,
                    $ids,
                ))),
                $lot->getGroups(),
            ),
        ];
    }

    /**
     * A lot's groups as names, for the team counter: a student who has left is dropped, as on the
     * group creation screen.
     *
     * @return array{id: int, name: string, groups: list<list<string>>}
     */
    private function lotView(GroupBatch $lot, Program $program): array
    {
        $names = [];
        foreach ($program->getStudents() as $student) {
            $names[(int) $student->getId()] = $student->getShortDisplayName() ?? $student->getUsername();
        }

        return [
            'id' => (int) $lot->getId(),
            'name' => $lot->getName(),
            'groups' => array_map(
                static fn (array $ids): array => array_values(array_filter(array_map(
                    static fn (int $id): ?string => $names[$id] ?? null,
                    $ids,
                ), static fn (?string $name): bool => null !== $name)),
                $lot->getGroups(),
            ),
        ];
    }
}
