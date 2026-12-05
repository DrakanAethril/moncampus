<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Entity\Progression;
use App\Entity\ProgressionSeance;
use App\Entity\ProgressionSequence;
use App\Entity\SequenceInstance;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\ProgressionSlotComposition;
use App\Enum\ProgressionSlotTopicScope;
use App\Repository\ProgressionRepository;
use App\Repository\ProgressionSequenceRepository;
use App\Repository\SchoolYearRepository;
use App\Repository\SequenceInstanceRepository;
use App\Repository\TopicRepository;
use App\Security\Voter\ProgressionVoter;
use App\Service\JsonRequestPayload;
use App\Service\ProgressionSequenceAvailability;
use App\Service\ProgressionSlotPool;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The progressions pédagogiques as the connector reaches them - the doors of
 * App\Controller\ProgressionController, in the same order, and the one shape a progression is
 * described in, so that reading it and every write answer it the same way.
 *
 * A progression is reached through App\Security\Voter\ProgressionVoter::EDIT (its owner, a
 * co-animator named on it, staff); a matière through the current school year's Topic::$teachers or
 * a progression that names the teacher. The school year is the screens' own: the current one
 * (SchoolYearRepository::findCurrentOrMostRecent()), which is the only one the progression list shows.
 *
 * A séquence enters a progression only once ProgressionSequenceAvailability says so - a copy of the
 * class (a SequenceInstance) made by one of the plan's teachers, and planned by no other progression.
 */
final readonly class McpProgressions
{
    public function __construct(
        private SchoolYearRepository $schoolYears,
        private TopicRepository $topics,
        private ProgressionRepository $progressions,
        private ProgressionSequenceRepository $progressionSequences,
        private SequenceInstanceRepository $sequenceInstances,
        private ProgressionSequenceAvailability $availability,
        private ProgressionSlotPool $slotPool,
        private AuthorizationCheckerInterface $authorization,
        private McpTimetable $timetable,
        private McpLinks $links,
    ) {
    }

    /**
     * The matières this teacher may plan this school year: the ones they hold, plus the ones whose
     * progression names them - in the order the progression list shows them.
     *
     * @return list<Topic>
     */
    public function reachableTopics(User $teacher): array
    {
        $schoolYear = $this->schoolYears->findCurrentOrMostRecent();
        if (null === $schoolYear) {
            return [];
        }

        $topics = [];
        foreach ($this->topics->findForTeacherInSchoolYear($teacher, $schoolYear) as $topic) {
            $topics[(int) $topic->getId()] = $topic;
        }
        foreach ($this->progressions->findForTeacher($teacher, $schoolYear) as $progression) {
            $topic = $progression->getTopic();
            if (null !== $topic && $this->authorization->isGranted(ProgressionVoter::EDIT, $progression)) {
                $topics[(int) $topic->getId()] ??= $topic;
            }
        }

        return array_values($topics);
    }

    /**
     * A matière the teacher HOLDS this school year - the creation screen's narrower list, where a
     * co-animator's door does not count: a plan is created by a titulaire.
     *
     * @throws McpToolException
     */
    public function heldTopic(User $teacher, int $topicId): Topic
    {
        $schoolYear = $this->schoolYears->findCurrentOrMostRecent();

        foreach (null === $schoolYear ? [] : $this->topics->findForTeacherInSchoolYear($teacher, $schoolYear) as $topic) {
            if ($topic->getId() === $topicId) {
                return $topic;
            }
        }

        throw new McpToolException(\sprintf('Matière %d introuvable parmi celles dont vous êtes titulaire cette année (voir progression_get sans argument).', $topicId));
    }

    /**
     * @throws McpToolException when the progression does not exist or is not this teacher's to edit
     */
    public function progression(int $id): Progression
    {
        $progression = $this->progressions->find($id);

        return $progression instanceof Progression && $this->authorization->isGranted(ProgressionVoter::EDIT, $progression)
            ? $progression
            : throw new McpToolException(\sprintf('Progression %d introuvable parmi les vôtres (voir progression_get).', $id));
    }

    /**
     * @throws McpToolException
     */
    public function sequence(Progression $progression, int $id): ProgressionSequence
    {
        foreach ($progression->getSequences() as $sequence) {
            if ((int) $sequence->getId() === $id) {
                return $sequence;
            }
        }

        throw new McpToolException(\sprintf('Séquence %d introuvable dans cette progression : c\'est l\'`id` d\'une séquence de la progression (progression_get), pas celui de la séquence de bibliothèque.', $id));
    }

    /**
     * A séance of the progression, wherever it sits, with the séquence holding it.
     *
     * @throws McpToolException
     */
    public function seance(Progression $progression, int $id): ProgressionSeance
    {
        foreach ($progression->getSequences() as $sequence) {
            foreach ($sequence->getSeances() as $seance) {
                if ((int) $seance->getId() === $id) {
                    return $seance;
                }
            }
        }

        throw new McpToolException(\sprintf('Séance %d introuvable dans cette progression : c\'est l\'`id` d\'une séance de la progression (progression_get).', $id));
    }

    /**
     * The séquences of a write that adds some, read whole before anything is written: each one a
     * copy of the class this progression may plan, named once, its options typed.
     *
     * @param list<JsonRequestPayload> $rows
     *
     * @return list<array{instance: SequenceInstance, startDate: ?\DateTimeImmutable, placeInTimetable: bool}>
     *
     * @throws McpToolException
     */
    public function sequenceRows(Progression $progression, array $rows): array
    {
        $read = [];
        $errors = [];
        $seen = [];

        foreach ($rows as $index => $row) {
            $label = \sprintf('sequences[%d]', $index);
            $id = $row->int('sequenceInstanceId');
            $instance = null === $id ? null : $this->sequenceInstances->find($id);

            if (!$instance instanceof SequenceInstance || !$this->availability->isAvailable($progression, $instance)) {
                $errors[] = \sprintf('%s : séquence de classe %s introuvable parmi celles que cette progression peut planifier (voir `unplannedSequences` dans progression_get ; une séquence de bibliothèque se copie d\'abord pour la classe avec sequence_instantiate).', $label, null === $id ? '(sans sequenceInstanceId)' : (string) $id);
                continue;
            }

            if (isset($seen[$id])) {
                $errors[] = \sprintf('%s : la séquence de classe %d est nommée deux fois.', $label, $id);
                continue;
            }
            $seen[$id] = true;

            try {
                $startDate = self::date($row, 'startDate');
            } catch (McpToolException $exception) {
                $errors[] = $label.' : '.$exception->getMessage();
                continue;
            }

            $read[] = [
                'instance' => $instance,
                'startDate' => $startDate,
                'placeInTimetable' => $row->bool('placeInTimetable', true),
            ];
        }

        if ([] !== $errors) {
            throw new McpToolException('Rien n\'a été écrit : corrigez les séquences signalées et renvoyez l\'appel.', $errors);
        }

        return $read;
    }

    /**
     * A day argument « AAAA-MM-JJ », null when absent or null.
     *
     * @throws McpToolException
     */
    public static function date(JsonRequestPayload $row, string $key): ?\DateTimeImmutable
    {
        $value = $row->toArray()[$key] ?? null;

        if (null === $value || '' === $value) {
            return null;
        }

        $date = \is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if (false === $date || $date->format('Y-m-d') !== $value) {
            throw new McpToolException(\sprintf('« %s » doit être une date AAAA-MM-JJ.', $key));
        }

        return $date;
    }

    /**
     * The « Créneaux utilisés » matière of a séquence, as the screen posts it: 'own' (the
     * progression's matière), 'all' (every matière the teacher holds with this class) or one of
     * those matières' id - resolved against ProgressionSlotPool::candidateTopics(), never looked up.
     *
     * @return array{0: ProgressionSlotTopicScope, 1: ?Topic}
     *
     * @throws McpToolException
     */
    public function slotTopic(Progression $progression, string|int $value): array
    {
        if ('own' === $value) {
            return [ProgressionSlotTopicScope::Own, null];
        }

        if ('all' === $value) {
            return [ProgressionSlotTopicScope::All, null];
        }

        foreach ($this->slotPool->candidateTopics($progression) as $topic) {
            if ((string) $topic->getId() === (string) $value) {
                return [ProgressionSlotTopicScope::Specific, $topic];
            }
        }

        throw new McpToolException(\sprintf('« slotTopic » : %s n\'est ni « own », ni « all », ni une matière que vous enseignez à cette classe.', (string) $value));
    }

    /** @throws McpToolException */
    public static function slotComposition(string $value): ProgressionSlotComposition
    {
        return ProgressionSlotComposition::tryFrom($value)
            ?? throw new McpToolException(\sprintf('« slotComposition » : « %s » n\'est pas une valeur connue (all, group, whole_class).', $value));
    }

    /**
     * A progression whole: its séquences and séances in order, each with its placements.
     *
     * @return array<string, mixed>
     */
    public function view(Progression $progression): array
    {
        $sequences = [];
        foreach ($this->progressionSequences->findOrderedForProgression($progression) as $sequence) {
            $sequences[] = $this->sequenceView($sequence);
        }

        $teachers = [];
        foreach ($progression->getTeachers() as $teacher) {
            $teachers[] = $teacher->getDisplayName();
        }

        return [
            'id' => $progression->getId(),
            'topic' => ['id' => $progression->getTopic()?->getId(), 'name' => $progression->getTopic()?->getName()],
            'program' => ['id' => $progression->getProgram()?->getId(), 'shortName' => $progression->getProgram()?->getDisplayShortName()],
            'teachers' => $teachers,
            'plannedMinutes' => $progression->getPlannedMinutes(),
            'placedMinutes' => $progression->getPlacedMinutes(),
            'evaluationsByNature' => $progression->getEvaluationCountsByNature(),
            'sequences' => $sequences,
            'url' => $this->links->url('app_progression_show', ['id' => $progression->getId()]),
        ];
    }

    /** @return array<string, mixed> */
    public function sequenceView(ProgressionSequence $sequence): array
    {
        $seances = [];
        $removed = [];
        foreach ($sequence->getSeances() as $seance) {
            if ($seance->isRemoved()) {
                $removed[] = ['id' => $seance->getId(), 'title' => $seance->getTitle()];
            } else {
                $seances[] = $this->seanceView($seance);
            }
        }

        $slotTopic = match ($sequence->getSlotTopicScope()) {
            ProgressionSlotTopicScope::Own => 'own',
            ProgressionSlotTopicScope::All => 'all',
            ProgressionSlotTopicScope::Specific => $sequence->getSlotTopic()?->getId() ?? 'own',
        };

        return [
            'id' => $sequence->getId(),
            'position' => $sequence->getPosition(),
            'title' => $sequence->getTitle(),
            'sequenceInstanceId' => $sequence->getSequenceInstance()?->getId(),
            'status' => $sequence->getStatus()->value,
            'placeInTimetable' => $sequence->isPlaceInTimetable(),
            'forcedStartDate' => $sequence->getForcedStartDate()?->format('Y-m-d'),
            'oneSeancePerWeek' => $sequence->isOneSeancePerWeek(),
            'slotComposition' => $sequence->getSlotComposition()->value,
            'slotTopic' => $slotTopic,
            'truncatedByNext' => $sequence->isTruncatedByNext(),
            'plannedMinutes' => $sequence->getPlannedMinutes(),
            'placedMinutes' => $sequence->getPlacedMinutes(),
            'firstDay' => $sequence->getFirstPlacedDay()?->format('Y-m-d'),
            'lastDay' => $sequence->getLastPlacedDay()?->format('Y-m-d'),
            'objectives' => $this->timetable->plain($sequence->getSequenceInstance()?->getObjectifs()),
            'seances' => $seances,
            'removedSeances' => $removed,
            'url' => $this->links->url('app_progression_placement', ['id' => $sequence->getProgression()?->getId(), 'sequenceId' => $sequence->getId()]),
        ];
    }

    /** @return array<string, mixed> */
    public function seanceView(ProgressionSeance $seance): array
    {
        $placed = [];
        foreach ($seance->getActivePlacements() as $placement) {
            $placed[] = [
                'sessionId' => $placement->getLessonSession()?->getId(),
                'date' => $placement->getLessonSession()?->getDay()?->format('Y-m-d'),
                'start' => $placement->getLessonSession()?->getStartHour()?->format('H:i'),
                'minutes' => $placement->getDurationMinutes(),
                'confirmed' => $placement->isConfirmed(),
            ];
        }

        return [
            'id' => $seance->getId(),
            'title' => $seance->getTitle(),
            'seanceInstanceId' => $seance->getSeanceInstance()?->getId(),
            'plannedMinutes' => $seance->getPlannedMinutesOrZero(),
            'status' => $seance->getStatus()->value,
            'evaluation' => $seance->getEvaluationNature()?->value,
            'perGroup' => $seance->isPerGroup(),
            'objectives' => $this->timetable->plain($seance->getSeanceInstance()?->getObjectifs()),
            'placements' => $placed,
        ];
    }

    /**
     * A copy of the class not planned yet, as the « séquences non affectées » rail shows it.
     *
     * @return array<string, mixed>
     */
    public function instanceView(SequenceInstance $instance): array
    {
        $minutes = 0;
        foreach ($instance->getSeanceInstances() as $seance) {
            $minutes += (int) round((float) ($seance->getDuree() ?? '0'));
        }

        return [
            'sequenceInstanceId' => $instance->getId(),
            'title' => $instance->getTitre(),
            'sourceSequenceId' => $instance->getSourceTemplate()?->getId(),
            'seances' => $instance->getSeanceInstances()->count(),
            'minutes' => $minutes,
            'objectives' => $this->timetable->plain($instance->getObjectifs()),
        ];
    }
}
