<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CollaborativeDocumentCopy;
use App\Entity\CollaborativeDocumentShare;
use App\Entity\OfficeFile;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CollaborativeDocumentCopy>
 */
class CollaborativeDocumentCopyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CollaborativeDocumentCopy::class);
    }

    public function findOneByOfficeFile(OfficeFile $file): ?CollaborativeDocumentCopy
    {
        return $this->findOneBy(['officeFile' => $file]);
    }

    /**
     * The copies a student is a member of, on shares and documents still standing. Whether each is
     * open *now* is the access rule's to say (CollaborativeDocumentAccess), not this query's.
     *
     * @return list<CollaborativeDocumentCopy>
     */
    public function findForStudent(User $student): array
    {
        /* @var list<CollaborativeDocumentCopy> */
        return $this->createQueryBuilder('copy')
            ->addSelect('share', 'document', 'file', 'program')
            ->join('copy.members', 'membership')
            ->join('copy.share', 'share')
            ->join('share.document', 'document')
            ->join('share.program', 'program')
            ->join('copy.officeFile', 'file')
            ->where('membership.student = :student')
            ->andWhere('share.deletedAt IS NULL')
            ->andWhere('document.deletedAt IS NULL')
            ->setParameter('student', $student)
            ->orderBy('share.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * When each share's copy holding this student was frozen - the hand-in of a travail à faire of
     * that nature (design/validated/collaborative-office-documents.md §7). A share whose copy is not
     * frozen, or that has no copy for them, is absent.
     *
     * @param list<CollaborativeDocumentShare> $shares
     *
     * @return array<int, \DateTimeImmutable> by share id
     */
    public function findFrozenDatesForStudent(array $shares, User $student): array
    {
        if ([] === $shares) {
            return [];
        }

        /** @var list<array{shareId: int|string, frozenAt: \DateTimeImmutable}> $rows */
        $rows = $this->createQueryBuilder('copy')
            ->select('IDENTITY(copy.share) AS shareId', 'file.frozenAt AS frozenAt')
            ->join('copy.members', 'membership')
            ->join('copy.officeFile', 'file')
            ->where('membership.student = :student')
            ->andWhere('copy.share IN (:shares)')
            ->andWhere('file.frozenAt IS NOT NULL')
            ->setParameter('student', $student)
            ->setParameter('shares', $shares)
            ->getQuery()
            ->getResult();

        $dates = [];
        foreach ($rows as $row) {
            $dates[(int) $row['shareId']] = $row['frozenAt'];
        }

        return $dates;
    }

    /**
     * Who of these students has their copy frozen, by share - the follow-up of the travail à faire.
     *
     * @return array<int, \DateTimeImmutable> frozen date by student id
     */
    public function findFrozenDatesByStudent(CollaborativeDocumentShare $share): array
    {
        /** @var list<array{studentId: int|string, frozenAt: \DateTimeImmutable}> $rows */
        $rows = $this->createQueryBuilder('copy')
            ->select('IDENTITY(membership.student) AS studentId', 'file.frozenAt AS frozenAt')
            ->join('copy.members', 'membership')
            ->join('copy.officeFile', 'file')
            ->where('copy.share = :share')
            ->andWhere('file.frozenAt IS NOT NULL')
            ->setParameter('share', $share)
            ->getQuery()
            ->getResult();

        $dates = [];
        foreach ($rows as $row) {
            $dates[(int) $row['studentId']] = $row['frozenAt'];
        }

        return $dates;
    }
}
