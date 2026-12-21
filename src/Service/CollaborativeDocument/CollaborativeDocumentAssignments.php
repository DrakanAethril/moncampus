<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

use App\Entity\Assignment;
use App\Entity\CollaborativeDocumentShare;
use App\Entity\User;
use App\Enum\AssignmentAudienceType;
use App\Enum\AssignmentNature;
use App\Repository\AssignmentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The travail à faire a share may become (design/validated/collaborative-office-documents.md §7),
 * made by Formatool like a survey's (SurveyLauncher::assignmentFor()): the teacher never fills in a
 * second one.
 *
 * **The dates have one source, the share**: the travail's deadline is « Modifiable jusqu'au », its
 * publication « Ouvert à partir du », and its students are the share's members. sync() is called by
 * every gesture that moves any of them; the travail's own form shows them without letting them be
 * changed.
 *
 * Its hand-in is the copy frozen, read by StudentWorkBoard - nothing is written for it.
 */
final class CollaborativeDocumentAssignments
{
    public function __construct(
        private readonly AssignmentRepository $assignmentRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function of(CollaborativeDocumentShare $share): ?Assignment
    {
        if (null === $share->getId()) {
            return null;
        }

        return $this->assignmentRepository->findOneBy(['collaborativeDocumentShare' => $share, 'deletedAt' => null]);
    }

    /** @throws CollaborativeDocumentRefused */
    public function attach(CollaborativeDocumentShare $share): Assignment
    {
        $existing = $this->of($share);
        if (null !== $existing) {
            return $existing;
        }

        if (null === $share->getEditableUntil()) {
            throw new CollaborativeDocumentRefused('collabShareEditableUntilRequiredMessage');
        }

        $assignment = new Assignment($share->getProgram());
        $assignment->setNature(AssignmentNature::CollaborativeDocument);
        $assignment->setCollaborativeDocumentShare($share);
        $assignment->setAudienceType(AssignmentAudienceType::Manual);
        $assignment->setCreatedBy($share->getAuthor());
        $assignment->setMandatory(true);
        $assignment->setGraded(false);
        $assignment->setGradebookEvaluation(null);
        $assignment->setMinimumScorePercent(null);
        $assignment->setAcceptedFormats([]);
        $this->entityManager->persist($assignment);

        $this->apply($share, $assignment);

        return $assignment;
    }

    /** Copies the share's dates, title, instructions and members onto its travail, if it has one. */
    public function sync(CollaborativeDocumentShare $share): void
    {
        $assignment = $this->of($share);
        if (null !== $assignment) {
            $this->apply($share, $assignment);
        }
    }

    private function apply(CollaborativeDocumentShare $share, Assignment $assignment): void
    {
        $assignment->setTitle($share->getDocument()->getTitle());
        $assignment->setDescription($share->getInstructions() ?? $this->translator->trans('collabAssignmentDescriptionText'));
        // A reopened share with no end still needs a date: Assignment::$dueDate is NOT NULL.
        $assignment->setDueDate($share->getEditableUntil() ?? new \DateTimeImmutable('+3 months'));
        $assignment->setVisibleAt($share->getOpensAt() ?? $share->getCreatedAt());

        $members = [];
        foreach ($share->getCopies() as $copy) {
            foreach ($copy->getStudents() as $student) {
                $members[(int) $student->getId()] = $student;
            }
        }

        foreach ($assignment->getManualRecipients()->toArray() as $recipient) {
            if (!isset($members[(int) $recipient->getId()])) {
                $assignment->removeManualRecipient($recipient);
            }
        }
        foreach ($members as $student) {
            if (!$assignment->getManualRecipients()->contains($student)) {
                $assignment->addManualRecipient($student);
            }
        }
    }

    /** Removes the travail from the screens with its share; its hand-ins stay with the copies. */
    public function detach(CollaborativeDocumentShare $share, User $by): void
    {
        $this->of($share)?->delete($by);
    }
}
