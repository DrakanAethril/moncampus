<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

use App\Entity\CollaborativeDocumentShare;
use App\Entity\OfficeFile;
use App\Service\OnlyOffice\OfficeFileSaver;
use App\Service\OnlyOffice\OnlyOfficeCommandClient;
use App\Service\OnlyOffice\OnlyOfficeUnavailable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Freezing a share (design/validated/collaborative-office-documents.md §11), and the two gestures
 * that move its dates by hand, « Ouvrir maintenant » and « Rouvrir ».
 *
 * 1. At « Modifiable jusqu'au » (or on « Figer maintenant »), every copy's file is asked to freeze:
 *    any **new** opening by a student is in reading.
 * 2. A file somebody is in is told to save (`forcesave`) and to let everybody go (`drop`).
 * 3. The closing save that follows is the freeze revision, and the key moves (OfficeFileSaver).
 * 4. Without it within five minutes, the current version - the last checkpoint at worst - becomes
 *    the freeze revision, with a warning.
 * 5. If the share is a travail à faire, the freeze revision is the members' hand-in: read, not
 *    written (StudentWorkBoard).
 *
 * The scheduled pass carries it (app:collaborative-documents:advance); « Figer maintenant » only
 * starts it sooner. A file nobody is in is frozen at once.
 */
final class CollaborativeDocumentFreezer
{
    public const string CLOSING_SAVE_WAIT = '-5 minutes';

    public function __construct(
        private readonly OfficeFileSaver $saver,
        private readonly OnlyOfficeCommandClient $commands,
        private readonly CollaborativeDocumentAssignments $assignments,
        private readonly CollaborativeDocumentLive $live,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** « Figer maintenant »: editing ends now; the closing date never comes before it. */
    public function freezeNow(CollaborativeDocumentShare $share): void
    {
        $now = $this->clock->now();
        $closesAt = $share->getClosesAt();
        $share->setDates(
            null !== $share->getOpensAt() && $share->getOpensAt() > $now ? $now : $share->getOpensAt(),
            $now,
            null !== $closesAt && $closesAt < $now ? $now : $closesAt,
        );
        $this->assignments->sync($share);
        $this->entityManager->flush();

        $this->requestFreeze($share, $now);
        $this->live->shareChanged($share);
    }

    /**
     * « Modifier les dates »: the same rules as at sharing. An end of editing already past freezes
     * now; a later one never thaws a frozen copy - that is « Rouvrir », which says so.
     *
     * @throws CollaborativeDocumentRefused
     */
    public function reschedule(CollaborativeDocumentShare $share, ?\DateTimeImmutable $opensAt, ?\DateTimeImmutable $editableUntil, ?\DateTimeImmutable $closesAt): void
    {
        $refusal = CollaborativeDocumentSchedule::refusal($opensAt, $editableUntil, $closesAt, null !== $this->assignments->of($share));
        if (null !== $refusal) {
            throw new CollaborativeDocumentRefused($refusal);
        }

        $now = $this->clock->now();
        $share->setDates($opensAt, $editableUntil, $closesAt);
        $this->assignments->sync($share);
        $this->entityManager->flush();

        if (null !== $editableUntil && $editableUntil <= $now) {
            $this->requestFreeze($share, $now);
        }
        $this->live->shareChanged($share);
    }

    /** « Ouvrir maintenant ». */
    public function openNow(CollaborativeDocumentShare $share): void
    {
        $share->setDates($this->clock->now(), $share->getEditableUntil(), $share->getClosesAt());
        $this->assignments->sync($share);
        $this->entityManager->flush();
        $this->live->shareChanged($share);
    }

    /**
     * « Rouvrir »: a new « Modifiable jusqu'au », or none; every copy editable again under a new key.
     *
     * @throws CollaborativeDocumentRefused
     */
    public function reopen(CollaborativeDocumentShare $share, ?\DateTimeImmutable $editableUntil): void
    {
        $now = $this->clock->now();
        if (null !== $editableUntil && $editableUntil <= $now) {
            throw new CollaborativeDocumentRefused('collabShareReopenPastMessage');
        }
        if (null === $editableUntil && null !== $this->assignments->of($share)) {
            throw new CollaborativeDocumentRefused('collabShareEditableUntilRequiredMessage');
        }

        $closesAt = $share->getClosesAt();
        if (null !== $closesAt && (null === $editableUntil || $closesAt < $editableUntil)) {
            $closesAt = $editableUntil;
        }
        $share->setDates($share->getOpensAt(), $editableUntil, $closesAt);
        $this->assignments->sync($share);
        $this->entityManager->flush();

        foreach ($share->getCopies() as $copy) {
            $this->saver->unfreeze($copy->getOfficeFile());
        }
        $this->live->shareChanged($share);
    }

    /** Step 1, for every copy of the share, then step 2 at once. */
    public function requestFreeze(CollaborativeDocumentShare $share, \DateTimeImmutable $now): void
    {
        foreach ($share->getCopies() as $copy) {
            $copy->getOfficeFile()->requestFreeze($now);
        }
        $this->entityManager->flush();

        foreach ($share->getCopies() as $copy) {
            $this->advance($copy->getOfficeFile(), $now);
        }
    }

    /** Steps 2 to 4 for one file whose freeze is asked. Idempotent. */
    public function advance(OfficeFile $file, \DateTimeImmutable $now): void
    {
        if (!$file->isFreezing()) {
            return;
        }

        if (!$file->hasSession()) {
            $this->saver->freezeAsIs($file, $now);
            $this->live->fileChanged($file);

            return;
        }

        if (null === $file->getFreezeCommandsSentAt()) {
            try {
                $this->commands->forceSave($file->getEditingKey());
                $dropped = $this->commands->drop($file->getEditingKey());
            } catch (OnlyOfficeUnavailable $exception) {
                $this->logger->error('OnlyOffice could not be asked to close a file being frozen.', ['officeFile' => $file->getId(), 'exception' => $exception]);

                return;
            }

            if (OnlyOfficeCommandClient::KEY_NOT_FOUND === $dropped) {
                // OnlyOffice has nobody in it whatever the presence said: nothing more will come.
                $this->saver->freezeAsIs($file, $now);
                $this->live->fileChanged($file);

                return;
            }

            $file->markFreezeCommandsSent($now);
            $this->entityManager->flush();

            return;
        }

        if ($file->getFreezeCommandsSentAt() <= $now->modify(self::CLOSING_SAVE_WAIT)) {
            $this->logger->warning('No closing save came within five minutes of a freeze: the last version received is the freeze revision.', [
                'officeFile' => $file->getId(),
            ]);
            $this->saver->freezeAsIs($file, $now);
            $this->live->fileChanged($file);
        }
    }
}
