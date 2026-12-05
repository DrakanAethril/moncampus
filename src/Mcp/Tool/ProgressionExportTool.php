<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Enum\Feature;
use App\Enum\ProgressionExportMode;
use App\Mcp\McpLibraryAccess;
use App\Mcp\McpLinks;
use App\Mcp\McpProgressions;
use App\Mcp\McpTool;
use App\Mcp\McpToolCall;
use App\Mcp\McpToolException;
use App\Mcp\McpToolResult;
use App\Service\FileLibraryWriter;
use App\Service\FileLibraryWriteRefused;
use App\Service\FileUploadService;
use App\Service\GotenbergUnavailableException;
use App\Service\ProgressionQualiopiExporter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\String\Slugger\SluggerInterface;
use Twig\Environment;

/**
 * The progression's PDF export - the Qualiopi document of the « Exporter » button, dated or not -
 * produced by the screen's own exporter (App\Service\ProgressionQualiopiExporter) and **deposited in
 * the teacher's file library**: files reach the platform, never the other way, and the library is
 * where both readers find it again - the teacher through its address, Claude through file_read.
 *
 * Deposited through App\Service\FileLibraryWriter like any other file, so the quota holds. The file
 * carries the screen's name; a second export is a second file, never written over the first.
 */
final readonly class ProgressionExportTool implements McpTool
{
    public function __construct(
        private McpProgressions $progressions,
        private McpLibraryAccess $library,
        private ProgressionQualiopiExporter $exporter,
        private FileLibraryWriter $writer,
        private FileUploadService $uploads,
        private EntityManagerInterface $entityManager,
        private Environment $twig,
        private SluggerInterface $slugger,
        private ClockInterface $clock,
        private McpLinks $links,
    ) {
    }

    public function name(): string
    {
        return 'progression_export';
    }

    public function title(): string
    {
        return 'Exporter une progression en PDF';
    }

    public function description(): string
    {
        return 'Produit l\'export PDF d\'une progression (le document Qualiopi du bouton « Exporter ») et le dépose dans la bibliothèque de fichiers de l\'enseignant (folderId facultatif, la racine sinon). mode « dated » (par défaut) : séances datées sur les créneaux de l\'emploi du temps ; « undated » : la même progression sans dates, en durées. Renvoie le fileId (à lire avec file_read, ou à joindre ailleurs), le lien de téléchargement dans MonCampus et une adresse de téléchargement directe valable 15 minutes.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'progressionId' => ['type' => 'integer', 'description' => 'La progression (voir progression_get).'],
                'mode' => ['type' => 'string', 'enum' => ['dated', 'undated'], 'default' => 'dated'],
                'folderId' => ['type' => 'integer', 'description' => 'Dossier de la bibliothèque de fichiers où déposer le PDF (voir file_list).'],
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
        return [Feature::Progression, Feature::FileLibrary];
    }

    public function call(McpToolCall $call): McpToolResult
    {
        $progression = $this->progressions->progression($call->requiredId('progressionId'));
        $mode = ProgressionExportMode::tryFrom($call->arguments->string('mode', ProgressionExportMode::Dated->value))
            ?? throw new McpToolException('« mode » vaut « dated » ou « undated ».');
        $folder = $this->library->fileFolder($call->optionalId('folderId'));

        try {
            $pdf = $this->exporter->export(
                $progression,
                fn (string $template, array $context): string => $this->twig->render($template, $context),
                $this->clock->now()->setTime(0, 0),
                $call->user,
                $mode,
            );
        } catch (GotenbergUnavailableException) {
            throw new McpToolException('Le service qui fabrique les PDF ne répond pas pour le moment : réessayez dans quelques minutes, ou exportez depuis MonCampus.');
        }

        // The screen's own file name (ProgressionController::exportPdf()), so a PDF downloaded there
        // and one deposited here read the same in a teacher's folder.
        $name = \sprintf(
            'progression-%s-%s%s.pdf',
            (string) $this->slugger->slug($progression->getTopic()?->getName() ?? 'matiere')->lower(),
            (string) $this->slugger->slug($progression->getProgram()?->getDisplayShortName() ?? 'classe')->lower(),
            ProgressionExportMode::Undated === $mode ? '-sans-dates' : '',
        );

        try {
            $file = $this->writer->write($call->user, $folder, $name, $pdf);
        } catch (FileLibraryWriteRefused $refusal) {
            throw new McpToolException($refusal->getMessage());
        }
        $this->entityManager->flush();

        $download = $this->links->url('app_file_library_node_download', ['nodeId' => $file->getId()]);

        return McpToolResult::data(
            \sprintf('Export %s de la progression déposé dans la bibliothèque de fichiers : « %s ». Téléchargement : %s', ProgressionExportMode::Undated === $mode ? 'sans dates' : 'daté', $file->getName(), $download),
            [
                'fileId' => $file->getId(),
                'name' => $file->getName(),
                'sizeBytes' => $file->getSizeBytes(),
                'mode' => $mode->value,
                'downloadUrl' => $download,
                // Signed for a quarter of an hour, so Claude's own sandbox can fetch the bytes; the
                // address above is the one to give the teacher.
                'temporaryDownloadUrl' => $this->uploads->attachmentUrl((string) $file->getStorageKey(), (string) $file->getName()),
                'folderUrl' => $this->links->fileFolder($folder),
            ],
            ['kind' => 'file', 'id' => (int) $file->getId()],
        );
    }
}
