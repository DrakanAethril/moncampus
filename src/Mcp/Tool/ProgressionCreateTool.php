<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Entity\Progression;
use App\Enum\Feature;
use App\Mcp\McpProgressions;
use App\Mcp\McpTool;
use App\Mcp\McpToolCall;
use App\Mcp\McpToolException;
use App\Mcp\McpToolResult;
use App\Repository\ProgressionRepository;
use App\Service\ProgressionBuilder;
use App\Service\ProgressionPlacementService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Screen 3c through the connector: a progression for a matière the teacher holds this school year
 * and that has none, its séquences laid in the order given, then the automatic placement run once -
 * App\Controller\ProgressionController::create(), minus the form. Nothing is confirmed: the
 * placement stays « à valider » until progression_validate or the screen.
 */
final readonly class ProgressionCreateTool implements McpTool
{
    public function __construct(
        private McpProgressions $progressions,
        private ProgressionRepository $repository,
        private ProgressionBuilder $builder,
        private ProgressionPlacementService $placement,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function name(): string
    {
        return 'progression_create';
    }

    public function title(): string
    {
        return 'Créer une progression';
    }

    public function description(): string
    {
        return 'Crée la progression pédagogique d\'une matière dont l\'enseignant est titulaire cette année et qui n\'en a pas encore (topicId, voir progression_get), avec, facultatif, ses séquences dans l\'ordre : des séquences de la classe (sequenceInstanceId, voir `unplannedSequences` de progression_get, ou sequence_instantiate pour copier une séquence de bibliothèque). Les séances sont placées automatiquement sur les créneaux de l\'emploi du temps, à la suite, sans être validées. Renvoie la progression avec le placement obtenu.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'topicId' => ['type' => 'integer', 'description' => 'La matière (une classe, une année).'],
                'sequences' => self::sequencesSchema(),
            ],
            'required' => ['topicId'],
            'additionalProperties' => false,
        ];
    }

    /**
     * The séquences a write adds, shared with progression_add_sequences.
     *
     * @return array<string, mixed>
     */
    public static function sequencesSchema(): array
    {
        return [
            'type' => 'array',
            'description' => 'Les séquences de la classe à planifier, dans l\'ordre.',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'sequenceInstanceId' => ['type' => 'integer', 'description' => 'Une séquence copiée pour la classe.'],
                    'startDate' => ['type' => ['string', 'null'], 'description' => '« À partir de » (AAAA-MM-JJ) : la séquence commence au premier créneau de ce jour ou après, même si la précédente n\'est pas finie (elle est alors coupée). Absent : à la suite de la précédente.'],
                    'placeInTimetable' => ['type' => 'boolean', 'description' => '« Placer dans l\'EDT » (vrai par défaut). Faux : la séquence figure dans la progression sans occuper de créneau.'],
                ],
                'required' => ['sequenceInstanceId'],
                'additionalProperties' => false,
            ],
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
        $topic = $this->progressions->heldTopic($call->user, $call->requiredId('topicId'));

        $existing = $this->repository->findOneForTopic($topic);
        if (null !== $existing) {
            throw new McpToolException(\sprintf('La matière %s a déjà une progression (%d, de %s) : complétez-la avec progression_add_sequences%s.', $topic->getName(), (int) $existing->getId(), $existing->getTeacher()?->getDisplayName(), $existing->getTeacher() === $call->user || $existing->isCoTeacher($call->user) ? '' : ' une fois que son auteur vous y aura nommé co-animateur'));
        }

        $progression = new Progression($topic, $call->user);
        // Read before anything is persisted: a refused séquence writes nothing, not even the plan.
        $rows = $this->progressions->sequenceRows($progression, $call->arguments->objects('sequences'));

        $this->entityManager->persist($progression);
        foreach ($rows as $row) {
            $this->builder->addSequence($progression, $row['instance'], $row['startDate'], $row['placeInTimetable']);
        }
        $this->entityManager->flush();
        $this->placement->replan($progression);
        $this->entityManager->flush();

        return McpToolResult::data(
            \sprintf('Progression de %s (%s) créée avec %d séquences, placement à valider : %s', $topic->getName(), $topic->getProgram()?->getDisplayShortName(), \count($rows), $this->progressions->view($progression)['url']),
            ['progression' => $this->progressions->view($progression)],
            ['kind' => 'progression', 'id' => (int) $progression->getId()],
        );
    }
}
