<?php

declare(strict_types=1);

namespace App\Service\ClassBoard;

use App\Entity\ClassBoard;
use App\Entity\Feedback;
use App\Entity\FileLibraryNode;
use App\Entity\GroupBatch;
use App\Entity\RandomDraw;
use App\Entity\SeanceTemplate;
use App\Entity\User;
use App\Enum\ClassBoardWidgetType;
use App\Repository\FeedbackRepository;
use App\Repository\FileLibraryNodeRepository;
use App\Repository\GroupBatchRepository;
use App\Repository\RandomDrawRepository;
use App\Repository\SeanceTemplateRepository;
use App\Security\Voter\FileLibraryVoter;
use App\Security\Voter\SequenceTemplateVoter;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Somebody's own things placed on a board - a file, a séance of the library, a lot of groups, a
 * saved draw, a feedback - and who may read them there (design/validated/tableau-virtuel.md, §12).
 *
 * The person looking at the board reads what they could read anyway. Beyond that, **what is placed
 * on a shared board is shown to everybody who works on it**: the image its owner put there is part
 * of the board. Two conditions hold that door:
 * - the thing is in the *stored* layout - an id merely sent by the page opens nothing;
 * - whoever it belongs to still works on the board - a colleague taken off it takes their things.
 *
 * And nothing enters the stored layout that the person saving could not read themself
 * (keepReadable()): without it, a colleague would place any id of the owner's library and read it.
 */
final class ClassBoardSources
{
    public function __construct(
        private readonly FileLibraryNodeRepository $fileRepository,
        private readonly SeanceTemplateRepository $seanceRepository,
        private readonly GroupBatchRepository $lotRepository,
        private readonly RandomDrawRepository $drawRepository,
        private readonly FeedbackRepository $feedbackRepository,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    public function file(ClassBoard $board, int $id): ?FileLibraryNode
    {
        $file = $this->fileRepository->find($id);
        if (null === $file || !$file->isFile() || $file->isDeleted()) {
            return null;
        }

        return $this->mayReadFile($file) || ($this->isPlaced($board, 'fileId', $id) && $board->isOpenTo($file->getOwner())) ? $file : null;
    }

    public function seance(ClassBoard $board, int $id): ?SeanceTemplate
    {
        $seance = $this->seanceRepository->find($id);
        $teacher = $seance?->getSequenceTemplate()?->getTeacher();
        if (null === $seance || null === $seance->getSequenceTemplate()) {
            return null;
        }

        return $this->mayReadSeance($seance) || (null !== $teacher && $this->isPlaced($board, 'seanceId', $id) && $board->isOpenTo($teacher)) ? $seance : null;
    }

    /** A lot of the board's own class, made by - or shared with - somebody who works on the board. */
    public function lot(ClassBoard $board, int $id, User $viewer): ?GroupBatch
    {
        $lot = $this->lotRepository->find($id);
        if (null === $lot || $lot->getProgram() !== $board->getProgram()) {
            return null;
        }
        if ($this->mayReadLot($lot, $viewer)) {
            return $lot;
        }
        if (!$this->isPlaced($board, 'batchId', $id)) {
            return null;
        }

        foreach ([$board->getOwner(), ...$board->getSharedTeachers()] as $person) {
            if ($this->mayReadLot($lot, $person)) {
                return $lot;
            }
        }

        return null;
    }

    /** A colleague's saved draw on the board's own class: read, never written - its history is theirs. */
    public function colleaguesDraw(ClassBoard $board, int $id): ?RandomDraw
    {
        $draw = $this->drawRepository->find($id);

        return null !== $draw && $draw->getProgram() === $board->getProgram() && $this->isPlaced($board, 'drawId', $id) && $board->isOpenTo($draw->getTeacher())
            ? $draw
            : null;
    }

    public function colleaguesFeedback(ClassBoard $board, int $id): ?Feedback
    {
        $feedback = $this->feedbackRepository->find($id);

        // A feedback may be several people's: one of them on the board is enough.
        return null !== $feedback && $this->isPlaced($board, 'feedbackId', $id) && array_any([$feedback->getOwner(), ...$feedback->getSharedWith()], $board->isOpenTo(...))
            ? $feedback
            : null;
    }

    /**
     * The layout about to be stored, without the things its author may not read: one already on the
     * board stays - it was somebody else's to place - and any other is forgotten, which leaves the
     * widget asking for a choice.
     *
     * @param list<array<string, mixed>> $widgets a layout ClassBoardLayout has normalised
     *
     * @return list<array<string, mixed>>
     */
    public function keepReadable(ClassBoard $board, array $widgets, User $author): array
    {
        foreach ($widgets as $index => $widget) {
            $type = ClassBoardWidgetType::tryFrom(\is_string($widget['type'] ?? null) ? $widget['type'] : '');
            $config = \is_array($widget['config'] ?? null) ? $widget['config'] : [];
            foreach (['fileId', 'seanceId', 'batchId', 'drawId', 'feedbackId'] as $key) {
                $id = $config[$key] ?? null;
                if (null === $type || !\is_int($id) || $this->isPlaced($board, $key, $id) || $this->mayPlace($key, $id, $author)) {
                    continue;
                }
                $config[$key] = null;
                $widgets[$index]['config'] = $config;
            }
        }

        return $widgets;
    }

    private function mayPlace(string $key, int $id, User $author): bool
    {
        return match ($key) {
            'fileId' => null !== ($file = $this->fileRepository->find($id)) && $this->mayReadFile($file),
            'seanceId' => null !== ($seance = $this->seanceRepository->find($id)) && $this->mayReadSeance($seance),
            'batchId' => null !== ($lot = $this->lotRepository->find($id)) && $this->mayReadLot($lot, $author),
            'drawId' => $this->drawRepository->find($id)?->getTeacher() === $author,
            'feedbackId' => true === $this->feedbackRepository->find($id)?->isOpenTo($author),
            default => false,
        };
    }

    private function isPlaced(ClassBoard $board, string $key, int $id): bool
    {
        foreach ($board->getLayout() as $widget) {
            if (\is_array($widget['config'] ?? null) && ($widget['config'][$key] ?? null) === $id) {
                return true;
            }
        }

        return false;
    }

    private function mayReadFile(FileLibraryNode $file): bool
    {
        return $this->authorizationChecker->isGranted(FileLibraryVoter::VIEW, $file);
    }

    private function mayReadSeance(SeanceTemplate $seance): bool
    {
        $sequence = $seance->getSequenceTemplate();

        return null !== $sequence && $this->authorizationChecker->isGranted(SequenceTemplateVoter::VIEW, $sequence);
    }

    private function mayReadLot(GroupBatch $lot, User $person): bool
    {
        return $lot->getTeacher() === $person || $lot->isSharedWith($person);
    }
}
