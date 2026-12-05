<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Entity\Program;
use App\Entity\SequenceInstance;
use App\Enum\Feature;
use App\Mcp\McpLibraryAccess;
use App\Mcp\McpProgressions;
use App\Mcp\McpTool;
use App\Mcp\McpToolCall;
use App\Mcp\McpToolException;
use App\Mcp\McpToolResult;
use App\Repository\ProgramRepository;
use App\Repository\SequenceInstanceRepository;
use App\Security\Voter\SequenceTemplateVoter;
use App\Service\SequenceInstantiationService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * « Instancier » a library séquence for one class of one school year - the frozen copy (a
 * SequenceInstance, its séances and phases) that a progression plans. The same door as
 * App\Controller\SequenceLibraryController::instantiate(): a séquence the teacher may edit, one of
 * their own classes running its timetable, and one copy per (séquence, class) whoever made it.
 *
 * Asked again for a copy the teacher already made, it answers that copy rather than a second one:
 * a retried call must not leave the class two frozen copies nobody can tell apart.
 */
final readonly class SequenceInstantiateTool implements McpTool
{
    public function __construct(
        private McpLibraryAccess $library,
        private ProgramRepository $programs,
        private SequenceInstanceRepository $instances,
        private SequenceInstantiationService $instantiation,
        private McpProgressions $progressions,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function name(): string
    {
        return 'sequence_instantiate';
    }

    public function title(): string
    {
        return 'Reprendre une séquence pour une classe';
    }

    public function description(): string
    {
        return 'Copie une séquence de la bibliothèque (sequenceId, voir library_list) pour une classe d\'une année scolaire (programId, voir whoami : chaque classe porte son année) : c\'est cette copie de classe (sequenceInstanceId), avec ses séances, que prend une progression. La copie est figée : modifier ensuite la séquence de bibliothèque ne la change pas. Une séquence ne se copie qu\'une fois par classe ; si vous l\'avez déjà copiée, la copie existante est renvoyée.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'sequenceId' => ['type' => 'integer', 'description' => 'La séquence de bibliothèque à reprendre.'],
                'programId' => ['type' => 'integer', 'description' => 'La classe (formation d\'une année scolaire) où l\'enseigner.'],
            ],
            'required' => ['sequenceId', 'programId'],
            'additionalProperties' => false,
        ];
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function features(): array
    {
        return [Feature::SequenceLibrary];
    }

    public function call(McpToolCall $call): McpToolResult
    {
        $template = $this->library->sequence($call->requiredId('sequenceId'), SequenceTemplateVoter::EDIT);
        $program = $this->program($call);

        if ($this->instances->hasInstanceFor($template, $program)) {
            foreach ($this->instances->findForProgramCreatedBy($program, $call->user) as $existing) {
                if ($existing->getSourceTemplate() === $template) {
                    return $this->answer($existing, $program, false);
                }
            }

            throw new McpToolException(\sprintf('La séquence « %s » a déjà été copiée pour %s par un collègue : une séquence ne se copie qu\'une fois par classe.', $template->getTitre(), $program->getDisplayShortName()));
        }

        $instance = $this->instantiation->instantiateSequence($template, $program, $call->user);
        // The service sets each séance's séquence on the owning side only: read back, the copy
        // would answer - and hand a progression built in the same conversation - no séance at all.
        $this->entityManager->refresh($instance);

        return $this->answer($instance, $program, true);
    }

    /**
     * One of the teacher's own classes running its timetable - the screen's picker
     * (SequenceLibraryController::instantiablePrograms()), whatever the school year.
     *
     * @throws McpToolException
     */
    private function program(McpToolCall $call): Program
    {
        $id = $call->requiredId('programId');

        foreach ($this->programs->findAllForTeacher($call->user) as $program) {
            if ($program->getId() === $id && $program->isTimetableManagementEnabled()) {
                return $program;
            }
        }

        throw new McpToolException(\sprintf('Classe %d introuvable parmi celles où vous enseignez avec un emploi du temps géré dans MonCampus (voir whoami).', $id));
    }

    private function answer(SequenceInstance $instance, Program $program, bool $created): McpToolResult
    {
        $seances = [];
        foreach ($instance->getSeanceInstances() as $seance) {
            $seances[] = [
                'seanceInstanceId' => $seance->getId(),
                'order' => $seance->getOrdre(),
                'title' => $seance->getTitre(),
                'minutes' => (int) round((float) ($seance->getDuree() ?? '0')),
                'evaluation' => $seance->getEvaluationNature()?->value,
            ];
        }

        $schoolYear = $program->getSchoolYear();

        return McpToolResult::data(
            \sprintf(
                '%s « %s » pour %s : %d séances. Ajoutez-la à la progression de la matière avec progression_create ou progression_add_sequences (sequenceInstanceId %d).',
                $created ? 'Séquence copiée' : 'Séquence déjà copiée',
                $instance->getTitre(),
                $program->getDisplayShortName(),
                \count($seances),
                (int) $instance->getId(),
            ),
            $this->progressions->instanceView($instance) + [
                'created' => $created,
                'program' => [
                    'id' => $program->getId(),
                    'shortName' => $program->getDisplayShortName(),
                    'schoolYear' => null === $schoolYear ? null : ['id' => $schoolYear->getId(), 'start' => $schoolYear->getStartDate()?->format('Y-m-d'), 'end' => $schoolYear->getEndDate()?->format('Y-m-d')],
                ],
                'seanceList' => $seances,
            ],
            $created ? ['kind' => 'sequence_instance', 'id' => (int) $instance->getId()] : null,
        );
    }
}
