<?php

declare(strict_types=1);

namespace App\Service\CollaborativeDocument;

use App\Entity\CollaborativeDocumentCopy;
use App\Entity\OfficeFile;
use App\Entity\User;
use App\Enum\OfficeFileRevisionReason;
use App\Repository\OfficeFileRevisionRepository;
use App\Repository\UserRepository;

/**
 * Who wrote how much in each copy (design/validated/collaborative-office-documents.md §9): the sum
 * of `authors` over the copy's revisions, as OnlyOffice counted the changes. The teacher's changes
 * are counted apart and never given to a student: the bars of the members come first, then whoever
 * else wrote.
 *
 * A stale save is left out: it was not kept as the copy.
 */
final class CollaborativeDocumentContributions
{
    public function __construct(
        private readonly OfficeFileRevisionRepository $revisions,
        private readonly UserRepository $users,
    ) {
    }

    /**
     * @param list<CollaborativeDocumentCopy> $copies
     *
     * @return array<int, list<Contribution>> by copy id
     */
    public function of(array $copies): array
    {
        $files = array_map(static fn (CollaborativeDocumentCopy $copy): OfficeFile => $copy->getOfficeFile(), $copies);
        $counts = [];
        foreach ($this->revisions->findForFiles($files) as $revision) {
            if (OfficeFileRevisionReason::Stale === $revision->getReason()) {
                continue;
            }
            $fileId = (int) $revision->getOfficeFile()->getId();
            foreach ($revision->getAuthors() as $userId => $changes) {
                $counts[$fileId][$userId] = ($counts[$fileId][$userId] ?? 0) + $changes;
            }
        }

        $userIds = [];
        foreach ($counts as $byUser) {
            $userIds = [...$userIds, ...array_keys($byUser)];
        }
        $users = [];
        foreach ([] === $userIds ? [] : $this->users->findByIds(array_values(array_unique($userIds))) as $user) {
            $users[(int) $user->getId()] = $user;
        }

        $contributions = [];
        foreach ($copies as $copy) {
            $byUser = $counts[(int) $copy->getOfficeFile()->getId()] ?? [];
            $total = array_sum($byUser);
            $rows = [];
            foreach ($copy->getStudents() as $student) {
                $changes = $byUser[(int) $student->getId()] ?? 0;
                $rows[] = new Contribution($student, $changes, self::percent($changes, $total), true);
                unset($byUser[(int) $student->getId()]);
            }
            foreach ($byUser as $userId => $changes) {
                if (isset($users[$userId])) {
                    $rows[] = new Contribution($users[$userId], $changes, self::percent($changes, $total), false);
                }
            }
            $contributions[(int) $copy->getId()] = $rows;
        }

        return $contributions;
    }

    /**
     * The people OnlyOffice says are in these files now.
     *
     * @param list<OfficeFile> $files
     *
     * @return array<int, list<User>> by file id
     */
    public function presence(array $files): array
    {
        $ids = [];
        foreach ($files as $file) {
            $ids = [...$ids, ...$file->getConnectedUserIds()];
        }
        $users = [];
        foreach ([] === $ids ? [] : $this->users->findByIds(array_values(array_unique($ids))) as $user) {
            $users[(int) $user->getId()] = $user;
        }

        $presence = [];
        foreach ($files as $file) {
            $presence[(int) $file->getId()] = array_values(array_filter(array_map(static fn (int $id): ?User => $users[$id] ?? null, $file->getConnectedUserIds())));
        }

        return $presence;
    }

    private static function percent(int $changes, int $total): int
    {
        return 0 === $total ? 0 : (int) round(100 * $changes / $total);
    }
}
