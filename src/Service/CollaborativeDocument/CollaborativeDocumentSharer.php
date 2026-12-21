<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

use App\Entity\CollaborativeDocument;
use App\Entity\CollaborativeDocumentCopy;
use App\Entity\CollaborativeDocumentShare;
use App\Entity\GroupBatch;
use App\Entity\Program;
use App\Entity\User;
use App\Enum\CollaborativeDocumentDistribution;
use App\Repository\OfficeFileRevisionRepository;
use App\Service\OnlyOffice\OfficeFileSaver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * « Partager à des élèves » (design/validated/collaborative-office-documents.md §5, §9): the copies
 * and their members, made at once, under a lock per document - the counterpart of SurveyLauncher.
 *
 * - **Each copy is a copy of the document's current file**: writing in the document afterwards
 *   touches none of them. As long as no copy has been written to, « Recopier depuis le document »
 *   replaces them all by the document as it stands.
 * - **The members are copied** from the lot's groups, the class, the student or the students
 *   chosen: a lot changed afterwards moves nobody. The share's author moves people by hand.
 * - A student sits in one copy of a share at most.
 */
final class CollaborativeDocumentSharer
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OfficeFileSaver $saver,
        private readonly OfficeFileRevisionRepository $revisions,
        private readonly CollaborativeDocumentAssignments $assignments,
        private readonly LockFactory $lockFactory,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * The students of a class a share may reach: enrolled, accounts still active, in name order.
     *
     * @return list<User>
     */
    public static function studentsOf(Program $program): array
    {
        $students = array_values(array_filter(
            $program->getStudents()->toArray(),
            static fn (User $student): bool => null === $student->getInactiveDate(),
        ));
        usort($students, static fn (User $a, User $b): int => strcoll(mb_strtolower($a->getLastFirstName() ?? $a->getUsername()), mb_strtolower($b->getLastFirstName() ?? $b->getUsername())));

        return $students;
    }

    /**
     * The copies a share would make, and for whom - the preview and the share itself read this one
     * plan, so that what the screen announced is what is made.
     *
     * @return list<PlannedCopy>
     */
    public function plan(CollaborativeDocumentShareRequest $request): array
    {
        $students = self::studentsOf($request->program);
        $byId = [];
        foreach ($students as $student) {
            $byId[(int) $student->getId()] = $student;
        }

        return match ($request->distribution) {
            CollaborativeDocumentDistribution::WholeClass => [] === $students ? [] : [new PlannedCopy($this->translator->trans('collabCopyWholeClassLabel'), $students)],
            CollaborativeDocumentDistribution::PerStudent => array_map(static fn (User $student): PlannedCopy => new PlannedCopy(self::nameOf($student), [$student]), $students),
            CollaborativeDocumentDistribution::SelectedStudents => array_values(array_map(
                static fn (User $student): PlannedCopy => new PlannedCopy(self::nameOf($student), [$student]),
                array_filter($students, static fn (User $student): bool => \in_array((int) $student->getId(), $request->selectedStudentIds, true)),
            )),
            CollaborativeDocumentDistribution::PerGroup => $this->planGroups($request->groupBatch, $byId),
        };
    }

    /**
     * @throws CollaborativeDocumentRefused
     */
    public function share(CollaborativeDocument $document, User $author, CollaborativeDocumentShareRequest $request): CollaborativeDocumentShare
    {
        $refusal = CollaborativeDocumentSchedule::refusal($request->opensAt, $request->editableUntil, $request->closesAt, $request->asAssignment);
        if (null !== $refusal) {
            throw new CollaborativeDocumentRefused($refusal);
        }

        if (CollaborativeDocumentDistribution::PerGroup === $request->distribution
            && (null === $request->groupBatch || $request->groupBatch->getProgram()->getId() !== $request->program->getId())) {
            throw new CollaborativeDocumentRefused('collabShareGroupBatchRequiredMessage');
        }

        $plan = $this->plan($request);
        if ([] === $plan) {
            throw new CollaborativeDocumentRefused('collabShareNobodyMessage');
        }

        $lock = $this->lockFactory->createLock('collaborative-document-share-'.(int) $document->getId(), 120);
        $lock->acquire(true);

        try {
            return $this->entityManager->wrapInTransaction(function () use ($document, $author, $request, $plan): CollaborativeDocumentShare {
                $share = new CollaborativeDocumentShare($document, $author, $request->program, $request->distribution);
                $share->setGroupBatch(CollaborativeDocumentDistribution::PerGroup === $request->distribution ? $request->groupBatch : null);
                $share->setDates($request->opensAt, $request->editableUntil, $request->closesAt);
                $share->setInstructions($request->instructions);
                $this->entityManager->persist($share);

                foreach ($plan as $position => $planned) {
                    $copy = new CollaborativeDocumentCopy($share, $planned->label, $position + 1, $this->saver->copyOf($document->getOfficeFile()));
                    foreach ($planned->students as $student) {
                        $copy->addMember($student);
                    }
                    $this->entityManager->persist($copy);
                }

                if ($request->asAssignment) {
                    $this->assignments->attach($share);
                }

                $this->entityManager->flush();

                return $share;
            });
        } finally {
            $lock->release();
        }
    }

    /** « Recopier depuis le document »: only while no copy was written to (§5). */
    public function mayRecopy(CollaborativeDocumentShare $share): bool
    {
        $files = array_map(static fn (CollaborativeDocumentCopy $copy) => $copy->getOfficeFile(), $share->getCopies());

        return !$this->revisions->anyWrittenSinceBirth($files)
            && [] === array_filter($files, static fn ($file): bool => $file->hasSession() || $file->isFrozen());
    }

    /** @throws CollaborativeDocumentRefused */
    public function recopy(CollaborativeDocumentShare $share): void
    {
        if (!$this->mayRecopy($share)) {
            throw new CollaborativeDocumentRefused('collabShareRecopyRefusedMessage');
        }

        $now = $this->clock->now();
        foreach ($share->getCopies() as $copy) {
            $this->saver->replaceWith($copy->getOfficeFile(), $share->getDocument()->getOfficeFile(), $now);
        }
    }

    /**
     * Puts a student in a copy, or takes them out of the share when `$target` is null. A student of
     * the class who was in no copy is added the same way.
     *
     * @throws CollaborativeDocumentRefused
     */
    public function move(CollaborativeDocumentShare $share, User $student, ?CollaborativeDocumentCopy $target): void
    {
        if (!\in_array($student, self::studentsOf($share->getProgram()), true) && null !== $target) {
            throw new CollaborativeDocumentRefused('collabShareStudentNotInClassMessage');
        }

        if (null !== $target && $target->getShare() !== $share) {
            throw new CollaborativeDocumentRefused('collabShareStudentNotInClassMessage');
        }

        foreach ($share->getCopies() as $copy) {
            if ($copy !== $target) {
                $copy->removeMember($student);
            }
        }
        $target?->addMember($student);

        $this->assignments->sync($share);
        $this->entityManager->flush();
    }

    /** @return list<User> the class's students in no copy of the share */
    public function studentsOutside(CollaborativeDocumentShare $share): array
    {
        return array_values(array_filter(
            self::studentsOf($share->getProgram()),
            static function (User $student) use ($share): bool {
                foreach ($share->getCopies() as $copy) {
                    if ($copy->hasMember($student)) {
                        return false;
                    }
                }

                return true;
            },
        ));
    }

    /**
     * @param array<int, User> $students the class's, by id
     *
     * @return list<PlannedCopy>
     */
    private function planGroups(?GroupBatch $batch, array $students): array
    {
        if (null === $batch) {
            return [];
        }

        $plan = [];
        $placed = [];
        foreach ($batch->getGroups() as $index => $ids) {
            $members = [];
            foreach ($ids as $id) {
                // A student who left the class since the lot was saved is nobody's copy; one listed
                // twice in a hand-edited lot goes to the first group.
                if (isset($students[$id]) && !isset($placed[$id])) {
                    $members[] = $students[$id];
                    $placed[$id] = true;
                }
            }
            if ([] !== $members) {
                $plan[] = new PlannedCopy($this->translator->trans('collabCopyGroupLabel', ['%number%' => $index + 1]), $members);
            }
        }

        return $plan;
    }

    private static function nameOf(User $student): string
    {
        return $student->getDisplayName() ?? $student->getUsername();
    }
}
