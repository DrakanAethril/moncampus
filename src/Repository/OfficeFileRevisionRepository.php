<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\OfficeFile;
use App\Entity\OfficeFileRevision;
use App\Enum\OfficeFileRevisionReason;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<OfficeFileRevision>
 */
class OfficeFileRevisionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OfficeFileRevision::class);
    }

    public function nextNumber(OfficeFile $file): int
    {
        $max = $this->createQueryBuilder('revision')
            ->select('MAX(revision.number)')
            ->where('revision.officeFile = :file')
            ->setParameter('file', $file)
            ->getQuery()
            ->getSingleScalarResult();

        return (is_numeric($max) ? (int) $max : 0) + 1;
    }

    /** The one checkpoint of a file (§4.5), if a forced save ever came. */
    public function findCheckpoint(OfficeFile $file): ?OfficeFileRevision
    {
        return $this->findOneBy(['officeFile' => $file, 'reason' => OfficeFileRevisionReason::Checkpoint]);
    }

    /** @return list<OfficeFileRevision> the latest first */
    public function findForFile(OfficeFile $file): array
    {
        /* @var list<OfficeFileRevision> */
        return $this->createQueryBuilder('revision')
            ->where('revision.officeFile = :file')
            ->setParameter('file', $file)
            ->orderBy('revision.number', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findLatestFreeze(OfficeFile $file): ?OfficeFileRevision
    {
        /* @var ?OfficeFileRevision */
        return $this->createQueryBuilder('revision')
            ->where('revision.officeFile = :file')
            ->andWhere('revision.reason = :reason')
            ->setParameter('file', $file)
            ->setParameter('reason', OfficeFileRevisionReason::Freeze)
            ->orderBy('revision.number', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Whether any of these files was written to since it was born: what « Recopier depuis le
     * document » asks (§5), since replacing a copy somebody wrote in would lose their work.
     *
     * @param list<OfficeFile> $files
     */
    public function anyWrittenSinceBirth(array $files): bool
    {
        if ([] === $files) {
            return false;
        }

        $count = $this->createQueryBuilder('revision')
            ->select('COUNT(revision.id)')
            ->where('revision.officeFile IN (:files)')
            ->andWhere('revision.reason != :initial')
            ->setParameter('files', $files)
            ->setParameter('initial', OfficeFileRevisionReason::Initial)
            ->getQuery()
            ->getSingleScalarResult();

        return is_numeric($count) && (int) $count > 0;
    }

    /**
     * Every revision of these files, for the contribution bars (CollaborativeDocumentContributions).
     *
     * @param list<OfficeFile> $files
     *
     * @return list<OfficeFileRevision>
     */
    public function findForFiles(array $files): array
    {
        if ([] === $files) {
            return [];
        }

        /* @var list<OfficeFileRevision> */
        return $this->createQueryBuilder('revision')
            ->where('revision.officeFile IN (:files)')
            ->setParameter('files', $files)
            ->getQuery()
            ->getResult();
    }

    /** @return list<string> every object a file's revisions point at, each once */
    public function storageKeysOf(OfficeFile $file): array
    {
        $keys = [];
        foreach ($this->findForFile($file) as $revision) {
            $keys[$revision->getStorageKey()] = true;
        }

        return array_keys($keys);
    }

    /** Whether another revision of the file still points at this object. */
    public function isReferenced(OfficeFile $file, string $storageKey, ?OfficeFileRevision $except = null): bool
    {
        foreach ($this->findForFile($file) as $revision) {
            if ($revision !== $except && $revision->getStorageKey() === $storageKey) {
                return true;
            }
        }

        return false;
    }
}
