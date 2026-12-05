<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Enum\Feature;
use App\Mcp\McpProgressions;
use App\Mcp\McpTool;
use App\Mcp\McpToolCall;
use App\Mcp\McpToolException;
use App\Mcp\McpToolResult;
use App\Service\ProgressionPlacementService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * « Valider le placement » of screen 2a, for one séquence or several: the placements are confirmed
 * (a later replan no longer moves them), the créneaux take the progression's matière, and each
 * séance is linked to its créneau, which is what « pré-remplir » the cahier de texte reads. No
 * cahier de texte is written - App\Service\ProgressionPlacementService::validate(), unchanged.
 */
final readonly class ProgressionValidateTool implements McpTool
{
    public function __construct(
        private McpProgressions $progressions,
        private ProgressionPlacementService $placement,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function name(): string
    {
        return 'progression_validate';
    }

    public function title(): string
    {
        return 'Valider le placement d\'une progression';
    }

    public function description(): string
    {
        return 'Valide le placement de séquences d\'une progression (`sequenceIds`, les `id` des séquences de la progression ; absent : toutes celles qui ont des séances placées), comme le bouton « Valider le placement » : les séances restent sur leurs créneaux même si l\'on réordonne ensuite, et le créneau prend la matière de la progression. À ne faire qu\'avec l\'accord de l\'enseignant, après lui avoir montré le placement.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'progressionId' => ['type' => 'integer'],
                'sequenceIds' => ['type' => 'array', 'items' => ['type' => 'integer']],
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
        $ids = $call->arguments->ids('sequenceIds');

        $sequences = [];
        if ([] === $ids) {
            foreach ($progression->getSequences() as $sequence) {
                if ($sequence->getPlacedMinutes() > 0) {
                    $sequences[] = $sequence;
                }
            }
        } else {
            foreach (array_unique($ids) as $id) {
                $sequences[] = $this->progressions->sequence($progression, $id);
            }
        }

        if ([] === $sequences) {
            throw new McpToolException('Aucune séquence de cette progression n\'a de séance placée : rien à valider.');
        }

        foreach ($sequences as $sequence) {
            $this->placement->validate($sequence);
        }
        $this->entityManager->flush();

        $view = $this->progressions->view($progression);

        return McpToolResult::data(
            \sprintf('Placement validé pour %d séquence(s) : %s', \count($sequences), $view['url']),
            ['progression' => $view],
        );
    }
}
