<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Enum\Feature;
use App\Mcp\McpProgressions;
use App\Mcp\McpTool;
use App\Mcp\McpToolCall;
use App\Mcp\McpToolException;
use App\Mcp\McpToolResult;
use App\Service\ProgressionBuilder;
use App\Service\ProgressionPlacementService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * « + Ajouter une séquence » on screen 5a, several at once: each séquence of the class appended at
 * the end of the progression, then one replan. All are checked before the first is added.
 */
final readonly class ProgressionAddSequencesTool implements McpTool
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
        return 'progression_add_sequences';
    }

    public function title(): string
    {
        return 'Ajouter des séquences à une progression';
    }

    public function description(): string
    {
        return 'Ajoute à la fin d\'une progression existante des séquences de la classe (sequenceInstanceId, voir `unplannedSequences` de progression_get, ou sequence_instantiate pour copier une séquence de bibliothèque), puis replace automatiquement les séances. Les séances dont le placement a été validé ne bougent pas. Pour changer ensuite l\'ordre ou les options d\'une séquence : progression_update.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'progressionId' => ['type' => 'integer'],
                'sequences' => ProgressionCreateTool::sequencesSchema(),
            ],
            'required' => ['progressionId', 'sequences'],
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
        $rows = $this->progressions->sequenceRows($progression, $call->arguments->objects('sequences'));

        if ([] === $rows) {
            throw new McpToolException('L\'argument « sequences » est obligatoire : au moins une séquence de la classe.');
        }

        foreach ($rows as $row) {
            $this->builder->addSequence($progression, $row['instance'], $row['startDate'], $row['placeInTimetable']);
        }
        $this->entityManager->flush();
        $this->placement->replan($progression);
        $this->entityManager->flush();

        $view = $this->progressions->view($progression);

        return McpToolResult::data(
            \sprintf('%d séquences ajoutées à la progression, placement à valider : %s', \count($rows), $view['url']),
            ['progression' => $view],
        );
    }
}
