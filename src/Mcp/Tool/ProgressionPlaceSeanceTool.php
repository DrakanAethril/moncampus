<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Entity\LessonSession;
use App\Enum\Feature;
use App\Mcp\McpProgressions;
use App\Mcp\McpTimetable;
use App\Mcp\McpTool;
use App\Mcp\McpToolCall;
use App\Mcp\McpToolException;
use App\Mcp\McpToolResult;
use App\Service\ProgressionPlacementService;
use App\Service\ProgressionSlotPool;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Screen 2b through the connector: one séance laid by hand on the créneaux named, « Scinder » (its
 * content spread over them in date order) or « Dupliquer » (the same séance on each, one per group),
 * through App\Service\ProgressionPlacementService::associate() - the screen's own door.
 *
 * The créneaux are resolved against the séquence's own pool (ProgressionSlotPool::forSequence()),
 * never looked up by id: a créneau outside it is one the next replan would undo, or a colleague's.
 * The refusal lists the créneaux the séance may take, which is what Claude needs to try again.
 */
final readonly class ProgressionPlaceSeanceTool implements McpTool
{
    public function __construct(
        private McpProgressions $progressions,
        private ProgressionSlotPool $slotPool,
        private ProgressionPlacementService $placement,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function name(): string
    {
        return 'progression_place_seance';
    }

    public function title(): string
    {
        return 'Placer une séance de progression';
    }

    public function description(): string
    {
        return 'Place à la main une séance d\'une progression (son `id`, voir progression_get) sur un ou plusieurs créneaux de l\'emploi du temps (sessionIds). mode « split » (par défaut) : la séance est répartie sur les créneaux dans l\'ordre des dates ; « duplicate » : la même séance sur chaque créneau, un par groupe. `minutes` fixe la durée prise sur chaque créneau (absent : selon le mode). Remplace le placement précédent de cette séance, sans le valider. Si un créneau ne convient pas, la réponse liste ceux que la séance peut prendre.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'progressionId' => ['type' => 'integer'],
                'seanceId' => ['type' => 'integer', 'description' => 'L\'`id` de la séance dans la progression.'],
                'sessionIds' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Les créneaux (sessionId de progression_get ou timetable_get).'],
                'mode' => ['type' => 'string', 'enum' => ['split', 'duplicate']],
                'minutes' => ['type' => 'integer', 'description' => 'Durée prise sur chaque créneau, en minutes.'],
            ],
            'required' => ['progressionId', 'seanceId', 'sessionIds'],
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
        $seance = $this->progressions->seance($progression, $call->requiredId('seanceId'));
        $sequence = $seance->getProgressionSequence() ?? throw new McpToolException('Séance sans séquence.');

        if ($seance->isRemoved()) {
            throw new McpToolException(\sprintf('La séance « %s » est retirée du plan : rétablissez-la d\'abord (progression_update, restoreSeances).', $seance->getTitle()));
        }

        $mode = $call->arguments->string('mode', 'split');
        if (!\in_array($mode, ['split', 'duplicate'], true)) {
            throw new McpToolException('« mode » vaut « split » ou « duplicate ».');
        }

        $minutes = $call->arguments->int('minutes');
        if (null !== $minutes && $minutes <= 0) {
            throw new McpToolException('« minutes » est une durée positive, en minutes.');
        }

        $eligible = [];
        foreach ($this->slotPool->forSequence($sequence) as $session) {
            $eligible[(int) $session->getId()] = $session;
        }

        $wanted = array_values(array_unique($call->arguments->ids('sessionIds')));
        if ([] === $wanted) {
            throw new McpToolException('L\'argument « sessionIds » est obligatoire : au moins un créneau.');
        }

        $picked = [];
        $refused = [];
        foreach ($wanted as $id) {
            if (isset($eligible[$id])) {
                $picked[] = $eligible[$id];
            } else {
                $refused[] = $id;
            }
        }

        if ([] !== $refused) {
            throw new McpToolException(\sprintf('Rien n\'a été placé : les créneaux %s ne sont pas de ceux que cette séquence peut utiliser (sa matière, sa composition). Créneaux possibles :', implode(', ', $refused)), array_map(self::describe(...), array_values($eligible)));
        }

        $this->placement->associate($seance, $picked, $mode, $minutes);
        $this->entityManager->flush();

        return McpToolResult::data(
            \sprintf('Séance « %s » placée sur %d créneau(x), à valider.', $seance->getTitle(), \count($picked)),
            ['seance' => $this->progressions->seanceView($seance), 'sequence' => $this->progressions->sequenceView($sequence)],
        );
    }

    private static function describe(LessonSession $session): string
    {
        return \sprintf(
            '%d : %s %s-%s (%d min)',
            (int) $session->getId(),
            $session->getDay()?->format('Y-m-d'),
            $session->getStartHour()?->format('H:i'),
            $session->getEndHour()?->format('H:i'),
            McpTimetable::minutes($session),
        );
    }
}
