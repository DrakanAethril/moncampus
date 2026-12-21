<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CollaborativeDocument;
use App\Entity\OfficeFile;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CollaborativeDocument>
 */
class CollaborativeDocumentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CollaborativeDocument::class);
    }

    /**
     * One's own documents and those one co-writes, the latest changed first.
     *
     * @return list<CollaborativeDocument>
     */
    public function findForUser(User $user): array
    {
        /* @var list<CollaborativeDocument> */
        return $this->createQueryBuilder('document')
            ->addSelect('file', 'owner')
            ->join('document.officeFile', 'file')
            ->join('document.owner', 'owner')
            ->leftJoin('document.coAuthors', 'coAuthor')
            ->where('document.deletedAt IS NULL')
            ->andWhere('document.owner = :user OR coAuthor = :user')
            ->setParameter('user', $user)
            ->orderBy('document.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findOneByOfficeFile(OfficeFile $file): ?CollaborativeDocument
    {
        return $this->findOneBy(['officeFile' => $file]);
    }

    /**
     * Deleted documents no share of which is left, deleted or not: nothing of a student's still
     * hangs on them (§5).
     *
     * @return list<CollaborativeDocument>
     */
    public function findDeletedWithoutShares(): array
    {
        /* @var list<CollaborativeDocument> */
        return $this->createQueryBuilder('document')
            ->where('document.deletedAt IS NOT NULL')
            ->andWhere('NOT EXISTS (SELECT s.id FROM App\Entity\CollaborativeDocumentShare s WHERE s.document = document)')
            ->getQuery()
            ->getResult();
    }
}
