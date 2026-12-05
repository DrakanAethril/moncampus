<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Entity\Progression;
use App\Enum\EvaluationNature;
use App\Enum\Feature;
use App\Mcp\McpProgressions;
use App\Mcp\McpTool;
use App\Mcp\McpToolCall;
use App\Mcp\McpToolException;
use App\Mcp\McpToolResult;
use App\Service\JsonRequestPayload;
use App\Service\ProgressionBuilder;
use App\Service\ProgressionPlacementService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Screens 5a and 2a's settings through the connector: the order of the séquences, and per séquence
 * its placement options (« Placer dans l'EDT », « À partir de », « Créneaux utilisés », one séance a
 * week), the order of its séances, a séance of this class only (« + Ajouter une séance »), a séance
 * taken out of the plan or put back (« Retirer » / « Rétablir »: the row stays), and « Réassocier
 * automatiquement ».
 *
 * An update names what it changes and touches nothing else. The whole call is read before anything
 * is written - one wrong id refuses all of it - then applied and replanned once, the way each
 * screen action replans.
 *
 * Nothing is deleted: a séquence is not taken out of a progression here, that stays the screen's.
 */
final readonly class ProgressionUpdateTool implements McpTool
{
    public function __construct(
        private McpProgressions $progressions,
        private ProgressionBuilder $builder,
        private ProgressionPlacementService $placement,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function name(): string
    {
        return 'progression_update';
    }

    public function title(): string
    {
        return 'Modifier une progression';
    }

    public function description(): string
    {
        return 'Modifie une progression : l\'ordre de ses séquences (`sequenceOrder`, les `id` des séquences de la progression), et pour chaque séquence nommée par son `id` (voir progression_get) : « Placer dans l\'EDT », « À partir de » (`startDate`, null pour l\'enlever), une séance par semaine au plus, les créneaux utilisés (composition : all, group, whole_class ; matière : own, all ou l\'id d\'une autre matière de la classe), l\'ordre des séances, des séances propres à cette classe à ajouter, des séances à retirer du plan ou à rétablir (elles restent dans la séquence), « Réassocier automatiquement ». Seuls les champs nommés changent. Les séances sont ensuite replacées automatiquement ; celles dont le placement a été validé ne bougent pas. Aucune séquence n\'est retirée par cet outil.';
    }

    public function inputSchema(): array
    {
        $ids = ['type' => 'array', 'items' => ['type' => 'integer']];

        return [
            'type' => 'object',
            'properties' => [
                'progressionId' => ['type' => 'integer'],
                'sequenceOrder' => $ids + ['description' => 'Les `id` des séquences de la progression dans le nouvel ordre. Une séquence non citée garde son rang relatif, à la fin.'],
                'sequences' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer', 'description' => 'L\'`id` de la séquence dans la progression.'],
                            'placeInTimetable' => ['type' => 'boolean'],
                            'startDate' => ['type' => ['string', 'null'], 'description' => 'AAAA-MM-JJ, ou null pour enchaîner après la précédente.'],
                            'oneSeancePerWeek' => ['type' => 'boolean'],
                            'slotComposition' => ['type' => 'string', 'enum' => ['all', 'group', 'whole_class'], 'description' => 'Tous les créneaux, ceux d\'un groupe seulement, ou ceux de la classe entière seulement.'],
                            'slotTopic' => ['type' => ['string', 'integer'], 'description' => '« own » (la matière de la progression), « all » (toutes vos matières avec cette classe) ou l\'id d\'une de ces matières.'],
                            'seanceOrder' => $ids + ['description' => 'Les `id` des séances de cette séquence dans le nouvel ordre.'],
                            'addSeances' => [
                                'type' => 'array',
                                'description' => 'Séances propres à cette classe, ajoutées à la fin de la séquence.',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'title' => ['type' => 'string'],
                                        'minutes' => ['type' => 'integer'],
                                        'evaluation' => ['type' => 'string', 'enum' => ['diagnostic', 'formative', 'summative']],
                                    ],
                                    'required' => ['title'],
                                    'additionalProperties' => false,
                                ],
                            ],
                            'removeSeances' => $ids + ['description' => 'Séances à retirer du plan : elles libèrent leurs créneaux et restent rétablissables.'],
                            'restoreSeances' => $ids + ['description' => 'Séances retirées à rétablir.'],
                            'reassociate' => ['type' => 'boolean', 'description' => 'Replace les séances dont le créneau a changé dans l\'emploi du temps (« à réassocier »).'],
                        ],
                        'required' => ['id'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['progressionId'],
            'additionalProperties' => false,
        ];
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function features(): array
    {
        return [Feature::Progression];
    }

    public function call(McpToolCall $call): McpToolResult
    {
        $progression = $this->progressions->progression($call->requiredId('progressionId'));
        $sequenceOrder = $this->sequenceOrder($progression, $call->arguments->ids('sequenceOrder'));

        $plans = [];
        $errors = [];
        foreach ($call->arguments->objects('sequences') as $index => $row) {
            try {
                $plans[] = $this->plan($progression, $row);
            } catch (McpToolException $exception) {
                $errors[] = \sprintf('sequences[%d] : %s', $index, implode(' ', [$exception->getMessage(), ...$exception->details]));
            }
        }

        if ([] !== $errors) {
            throw new McpToolException('Rien n\'a été modifié : corrigez ce qui est signalé et renvoyez l\'appel.', $errors);
        }

        if (null === $sequenceOrder && [] === $plans) {
            throw new McpToolException('Rien à modifier : nommez `sequenceOrder` ou au moins une séquence dans `sequences`.');
        }

        foreach ($plans as $plan) {
            $plan();
        }
        $this->entityManager->flush();

        if (null !== $sequenceOrder) {
            $this->builder->reorderSequences($progression, $sequenceOrder);
        }
        $this->placement->replan($progression);
        $this->entityManager->flush();

        $view = $this->progressions->view($progression);

        return McpToolResult::data(\sprintf('Progression modifiée, placement à valider : %s', $view['url']), ['progression' => $view]);
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>|null
     *
     * @throws McpToolException
     */
    private function sequenceOrder(Progression $progression, array $ids): ?array
    {
        if ([] === $ids) {
            return null;
        }

        foreach ($ids as $id) {
            $this->progressions->sequence($progression, $id);
        }

        if (\count($ids) !== \count(array_unique($ids))) {
            throw new McpToolException('« sequenceOrder » nomme deux fois la même séquence.');
        }

        return $ids;
    }

    /**
     * Reads one séquence's changes whole and returns them as the closure that applies them -
     * nothing is touched until every séquence of the call has been read.
     *
     * @throws McpToolException
     */
    private function plan(Progression $progression, JsonRequestPayload $row): \Closure
    {
        $sequence = $this->progressions->sequence($progression, $row->int('id') ?? 0);
        $fields = $row->toArray();

        $startDate = McpProgressions::date($row, 'startDate');
        $composition = \array_key_exists('slotComposition', $fields) ? McpProgressions::slotComposition($row->string('slotComposition')) : null;
        $slotTopicValue = $fields['slotTopic'] ?? null;
        if (null !== $slotTopicValue && !\is_string($slotTopicValue) && !\is_int($slotTopicValue)) {
            throw new McpToolException('« slotTopic » doit être « own », « all » ou un id de matière.');
        }
        $slotTopic = null === $slotTopicValue ? null : $this->progressions->slotTopic($progression, $slotTopicValue);

        $seanceOrder = $row->ids('seanceOrder');
        $remove = $row->ids('removeSeances');
        $restore = $row->ids('restoreSeances');
        foreach ([...$seanceOrder, ...$remove, ...$restore] as $seanceId) {
            if ($this->progressions->seance($progression, $seanceId)->getProgressionSequence() !== $sequence) {
                throw new McpToolException(\sprintf('La séance %d n\'appartient pas à la séquence %d.', $seanceId, (int) $sequence->getId()));
            }
        }
        if ([] !== array_intersect($remove, $restore)) {
            throw new McpToolException('Une même séance est à la fois retirée et rétablie.');
        }

        $additions = [];
        foreach ($row->objects('addSeances') as $index => $seance) {
            $title = trim($seance->string('title'));
            $minutes = $seance->int('minutes');
            $evaluation = $seance->string('evaluation');
            if ('' === $title) {
                throw new McpToolException(\sprintf('addSeances[%d] : le titre est obligatoire.', $index));
            }
            if (null !== $minutes && $minutes <= 0) {
                throw new McpToolException(\sprintf('addSeances[%d] : la durée se donne en minutes, positive.', $index));
            }
            if ('' !== $evaluation && null === EvaluationNature::tryFrom($evaluation)) {
                throw new McpToolException(\sprintf('addSeances[%d] : « evaluation » vaut diagnostic, formative ou summative.', $index));
            }
            $additions[] = [$title, $minutes, EvaluationNature::tryFrom($evaluation)];
        }

        return function () use ($progression, $sequence, $row, $fields, $startDate, $composition, $slotTopic, $seanceOrder, $remove, $restore, $additions): void {
            if (\array_key_exists('placeInTimetable', $fields)) {
                $sequence->setPlaceInTimetable($row->bool('placeInTimetable', true));
            }
            if (\array_key_exists('startDate', $fields)) {
                $sequence->setForcedStartDate($startDate);
            }
            if (\array_key_exists('oneSeancePerWeek', $fields)) {
                $sequence->setOneSeancePerWeek($row->bool('oneSeancePerWeek'));
            }
            if (null !== $composition) {
                $sequence->setSlotComposition($composition);
            }
            if (null !== $slotTopic) {
                $sequence->setSlotTopicScope($slotTopic[0])->setSlotTopic($slotTopic[1]);
            }

            foreach ($remove as $seanceId) {
                $this->progressions->seance($progression, $seanceId)->setRemoved(true)->clearPlacements();
            }
            foreach ($restore as $seanceId) {
                $this->progressions->seance($progression, $seanceId)->setRemoved(false);
            }
            foreach ($additions as [$title, $minutes, $evaluation]) {
                $this->builder->addAdHocSeance($sequence, $title, $minutes, $evaluation);
            }
            if ([] !== $seanceOrder) {
                $this->builder->reorderSeances($sequence, $seanceOrder);
            }
            if ($row->bool('reassociate')) {
                $this->placement->reassociate($sequence);
            }
        };
    }
}
