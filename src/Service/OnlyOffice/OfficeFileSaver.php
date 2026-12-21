<?php

declare(strict_types=1);

namespace App\Service\OnlyOffice;

use App\Entity\OfficeFile;
use App\Entity\OfficeFileRevision;
use App\Enum\OfficeFileRevisionReason;
use App\Repository\OfficeFileRevisionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * What a callback does to a file (design/validated/collaborative-office-documents.md §4.3 to §4.5,
 * §11), and the other writes that move its key: the freeze and the restoration.
 *
 * - **A save is never thrown away.** Nothing here reads a feature, a right or a date: what OnlyOffice
 *   hands back is stored, at worst as a revision that is not current, flagged (`stale`).
 * - **The key moves in the transaction of the revision that closes it** (§4.3): an opening that came
 *   in between would reopen the old file and overwrite the save. Hence one lock per file, then one
 *   transaction.
 * - The file goes through the antivirus like any upload. Infected: nothing is stored, the current
 *   version stays, the error is logged.
 * - `{"error": 0}` is answered **after** the bytes are in the bucket; otherwise 1, so that OnlyOffice
 *   keeps the file and tries again.
 */
final class OfficeFileSaver
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OfficeFileRevisionRepository $revisions,
        private readonly OfficeFileStorage $storage,
        private readonly OnlyOfficeUrls $urls,
        private readonly HttpClientInterface $httpClient,
        private readonly LockFactory $lockFactory,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Births a file from bytes, with its `initial` revision.
     */
    public function create(\App\Enum\OfficeFileType $type, string $bytes): OfficeFile
    {
        $token = bin2hex(random_bytes(16));
        $key = $this->storage->write($token, $type, $bytes);

        return $this->born(new OfficeFile($type, $key, \strlen($bytes), $token));
    }

    /** Births a file as a copy of another's current version (a share's copies, §5). */
    public function copyOf(OfficeFile $source): OfficeFile
    {
        $token = bin2hex(random_bytes(16));
        $key = $this->storage->copy($source->getStorageKey(), $token, $source->getType());

        return $this->born(new OfficeFile($source->getType(), $key, $source->getSize(), $token));
    }

    /**
     * Applies a callback. Answers OnlyOffice's own code: 0 handled, 1 try again.
     */
    public function handle(OfficeFile $file, OnlyOfficeCallback $callback): int
    {
        // Downloaded before the lock: a slow transfer must not hold the file against the next
        // callback, and nothing about the file is decided yet.
        $stored = null;
        if ($callback->carriesFile()) {
            try {
                $stored = $this->download($file, (string) $callback->url);
            } catch (\Throwable $exception) {
                $this->logger->error('An OnlyOffice save could not be stored; OnlyOffice is asked to try again.', [
                    'officeFile' => $file->getId(),
                    'status' => $callback->status,
                    'exception' => $exception,
                ]);

                return 1;
            }
        }

        $lock = $this->lockFactory->createLock('office-file-'.(int) $file->getId(), 60);
        $lock->acquire(true);

        try {
            $this->entityManager->refresh($file);
            $this->entityManager->wrapInTransaction(fn () => $this->apply($file, $callback, $stored));
        } finally {
            $lock->release();
        }

        return 0;
    }

    /**
     * The freeze, when OnlyOffice has nothing to send (§11): nobody is in the file, or its closing
     * save never came. The current version - the last checkpoint at worst - becomes the freeze
     * revision, and the key moves so that the next opening reads it.
     */
    public function freezeAsIs(OfficeFile $file, \DateTimeImmutable $now): void
    {
        $this->locked($file, function () use ($file, $now): void {
            if ($file->isFrozen()) {
                return;
            }

            $checkpoint = $this->revisions->findCheckpoint($file);
            if (null !== $checkpoint && $checkpoint->getStorageKey() === $file->getStorageKey()) {
                // The checkpoint *is* the current version: it becomes the freeze, nothing is copied.
                $checkpoint->promoteTo(OfficeFileRevisionReason::Freeze);
            } else {
                $this->addRevision($file, OfficeFileRevisionReason::Freeze, $file->getStorageKey(), $file->getSize(), $now, [], $file->getEditingKey());
            }

            $file->markFrozen($now);
            $file->renewEditingKey();
        });
    }

    /** « Rouvrir » (§11): editable again, under a new key. */
    public function unfreeze(OfficeFile $file): void
    {
        $this->locked($file, static function () use ($file): void {
            $file->unfreeze();
        });
    }

    /**
     * Makes an older revision the current version again (§9, « Révisions »): a new `restore`
     * revision pointing at the same object, and a new key - OnlyOffice must fetch it afresh.
     */
    public function restore(OfficeFile $file, OfficeFileRevision $revision, \DateTimeImmutable $now): void
    {
        $this->locked($file, function () use ($file, $revision, $now): void {
            $this->addRevision($file, OfficeFileRevisionReason::Restore, $revision->getStorageKey(), $revision->getSize(), $now, [], $file->getEditingKey());
            $file->replaceContent($revision->getStorageKey(), $revision->getSize(), $now);
            $file->renewEditingKey();
        });
    }

    /** Replaces a file's content by another's current version, under a new key (« Recopier »). */
    public function replaceWith(OfficeFile $file, OfficeFile $source, \DateTimeImmutable $now): void
    {
        $key = $this->storage->copy($source->getStorageKey(), $file->getToken(), $file->getType());
        $this->locked($file, function () use ($file, $source, $key, $now): void {
            foreach ($this->revisions->findForFile($file) as $revision) {
                $this->entityManager->remove($revision);
            }
            $this->entityManager->flush();
            $file->replaceContent($key, $source->getSize(), $now);
            $this->addRevision($file, OfficeFileRevisionReason::Initial, $key, $source->getSize(), $now, [], null, 1);
            $file->renewEditingKey();
        });
    }

    private function born(OfficeFile $file): OfficeFile
    {
        $this->entityManager->persist($file);
        $this->addRevision($file, OfficeFileRevisionReason::Initial, $file->getStorageKey(), $file->getSize(), $this->clock->now(), [], null, 1);

        return $file;
    }

    /** @param array{key: string, size: int}|null $stored */
    private function apply(OfficeFile $file, OnlyOfficeCallback $callback, ?array $stored): void
    {
        $now = $this->clock->now();
        $current = $callback->key === $file->getEditingKey();

        switch ($callback->status) {
            case OnlyOfficeCallback::EDITING:
                if ($current) {
                    $file->setPresence($callback->users, $now);
                }
                break;

            case OnlyOfficeCallback::CLOSED_UNCHANGED:
                if ($current) {
                    $file->setPresence([], $now);
                    if ($file->isFreezing()) {
                        // Nobody changed anything: the current version is the freeze.
                        $this->addRevision($file, OfficeFileRevisionReason::Freeze, $file->getStorageKey(), $file->getSize(), $now, [], $callback->key);
                        $file->markFrozen($now);
                        $file->renewEditingKey();
                    }
                }
                break;

            case OnlyOfficeCallback::READY_FOR_SAVING:
                if (null === $stored) {
                    break;
                }
                if (!$current) {
                    $this->storeStale($file, $callback, $stored, $now);
                    break;
                }
                $freezing = $file->isFreezing();
                $this->addRevision($file, $freezing ? OfficeFileRevisionReason::Freeze : OfficeFileRevisionReason::Close, $stored['key'], $stored['size'], $now, $this->authorsOfSession($file, $callback), $callback->key);
                $this->dropCheckpoint($file, $stored['key']);
                $file->replaceContent($stored['key'], $stored['size'], $now);
                if ($freezing) {
                    $file->markFrozen($now);
                }
                $file->renewEditingKey();
                break;

            case OnlyOfficeCallback::FORCE_SAVED:
                if (null === $stored) {
                    break;
                }
                if (!$current) {
                    $this->storeStale($file, $callback, $stored, $now);
                    break;
                }
                $checkpoint = $this->revisions->findCheckpoint($file);
                $authors = $this->authorsOfSession($file, $callback);
                if (null === $checkpoint) {
                    $this->addRevision($file, OfficeFileRevisionReason::Checkpoint, $stored['key'], $stored['size'], $now, $authors, $callback->key);
                } else {
                    $previous = $checkpoint->getStorageKey();
                    $checkpoint->rewrite($stored['key'], $stored['size'], $now, $authors, $callback->key);
                    $this->forgetUnlessReferenced($file, $previous, $checkpoint);
                }
                $file->replaceContent($stored['key'], $stored['size'], $now);
                $file->touch($now);
                break;

            case OnlyOfficeCallback::SAVE_ERROR:
            case OnlyOfficeCallback::FORCE_SAVE_ERROR:
                $this->logger->error('OnlyOffice reports that it could not save a file.', [
                    'officeFile' => $file->getId(),
                    'status' => $callback->status,
                    'key' => $callback->key,
                ]);
                break;
        }

        $this->entityManager->flush();
    }

    /**
     * The authors of a forced or closing save. OnlyOffice's `history` is cumulative under one key:
     * every forced save and the closing save repeat the changes since the session began (measured
     * on OnlyOffice 9.4, 2026-12-21), so counts are never added up - the larger of the callback's
     * and the checkpoint's, per person, is the session's.
     *
     * @return array<int, int>
     */
    private function authorsOfSession(OfficeFile $file, OnlyOfficeCallback $callback): array
    {
        $authors = $callback->authors;
        foreach ($this->revisions->findCheckpoint($file)?->getAuthors() ?? [] as $userId => $count) {
            $authors[$userId] = max($authors[$userId] ?? 0, $count);
        }

        return $authors;
    }

    /** @param array{key: string, size: int} $stored */
    private function storeStale(OfficeFile $file, OnlyOfficeCallback $callback, array $stored, \DateTimeImmutable $now): void
    {
        $this->addRevision($file, OfficeFileRevisionReason::Stale, $stored['key'], $stored['size'], $now, $callback->authors, $callback->key);
        $this->logger->warning('OnlyOffice returned a save under a key that is no longer the file\'s: kept as a stale revision.', [
            'officeFile' => $file->getId(),
            'key' => $callback->key,
            'current' => $file->getEditingKey(),
        ]);
    }

    /** The session's checkpoint goes once its closing save is in (§4.5: one checkpoint per file). */
    private function dropCheckpoint(OfficeFile $file, string $keptKey): void
    {
        $checkpoint = $this->revisions->findCheckpoint($file);
        if (null === $checkpoint) {
            return;
        }

        $key = $checkpoint->getStorageKey();
        $this->entityManager->remove($checkpoint);
        if ($key !== $keptKey) {
            $this->forgetUnlessReferenced($file, $key, $checkpoint);
        }
    }

    private function forgetUnlessReferenced(OfficeFile $file, string $key, OfficeFileRevision $except): void
    {
        if (!$this->revisions->isReferenced($file, $key, $except)) {
            $this->storage->forget($key);
        }
    }

    /** @param array<int, int> $authors */
    private function addRevision(OfficeFile $file, OfficeFileRevisionReason $reason, string $key, int $size, \DateTimeImmutable $at, array $authors, ?string $editingKey, ?int $number = null): OfficeFileRevision
    {
        $revision = new OfficeFileRevision($file, $number ?? $this->nextNumber($file), $reason, $key, $size, $at, $authors, $editingKey);
        $this->entityManager->persist($revision);

        return $revision;
    }

    /** Counts the revisions persisted in this unit of work too, which the query does not see yet. */
    private function nextNumber(OfficeFile $file): int
    {
        $next = null === $file->getId() ? 1 : $this->revisions->nextNumber($file);
        foreach ($this->entityManager->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof OfficeFileRevision && $entity->getOfficeFile() === $file) {
                $next = max($next, $entity->getNumber() + 1);
            }
        }

        return $next;
    }

    /** @return array{key: string, size: int} */
    private function download(OfficeFile $file, string $url): array
    {
        $bytes = $this->httpClient->request('GET', $this->urls->internalize($url), ['timeout' => 120])->getContent();
        if ('' === $bytes) {
            throw new \RuntimeException('OnlyOffice handed back an empty file.');
        }

        return ['key' => $this->storage->write($file->getToken(), $file->getType(), $bytes), 'size' => \strlen($bytes)];
    }

    private function locked(OfficeFile $file, callable $work): void
    {
        $lock = $this->lockFactory->createLock('office-file-'.(int) $file->getId(), 60);
        $lock->acquire(true);

        try {
            $this->entityManager->wrapInTransaction(function () use ($work): void {
                $work();
                $this->entityManager->flush();
            });
        } finally {
            $lock->release();
        }
    }
}
