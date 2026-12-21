<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\OfficeFile;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<OfficeFile>
 */
class OfficeFileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OfficeFile::class);
    }

    /**
     * The files somebody is in, or whose freeze is under way: what the scheduled pass looks at
     * (App\Command\AdvanceCollaborativeDocumentsCommand). A file nobody opens is never on it.
     *
     * @return list<OfficeFile>
     */
    public function findInSessionOrFreezing(): array
    {
        /* @var list<OfficeFile> */
        return $this->createQueryBuilder('file')
            ->where('file.sessionStartedAt IS NOT NULL')
            ->orWhere('file.freezeRequestedAt IS NOT NULL AND file.frozenAt IS NULL')
            ->getQuery()
            ->getResult();
    }
}
