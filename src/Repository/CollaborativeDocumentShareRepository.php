<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CollaborativeDocument;
use App\Entity\CollaborativeDocumentShare;
use App\Entity\Program;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CollaborativeDocumentShare>
 */
class CollaborativeDocumentShareRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CollaborativeDocumentShare::class);
    }

    /** @return list<CollaborativeDocumentShare> the latest first */
    public function findForDocument(CollaborativeDocument $document): array
    {
        /* @var list<CollaborativeDocumentShare> */
        return $this->createQueryBuilder('share')
            ->addSelect('program', 'author')
            ->join('share.program', 'program')
            ->join('share.author', 'author')
            ->where('share.document = :document')
            ->andWhere('share.deletedAt IS NULL')
            ->setParameter('document', $document)
            ->orderBy('share.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * The shares made to some classes, for the list's class filter.
     *
     * @param list<Program> $programs
     *
     * @return list<CollaborativeDocumentShare>
     */
    public function findForPrograms(array $programs): array
    {
        if ([] === $programs) {
            return [];
        }

        /* @var list<CollaborativeDocumentShare> */
        return $this->createQueryBuilder('share')
            ->addSelect('document', 'program', 'author')
            ->join('share.document', 'document')
            ->join('share.program', 'program')
            ->join('share.author', 'author')
            ->where('share.program IN (:programs)')
            ->andWhere('share.deletedAt IS NULL')
            ->andWhere('document.deletedAt IS NULL')
            ->setParameter('programs', $programs)
            ->orderBy('share.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Shares whose « Modifiable jusqu'au » has come (§11), deleted ones included: a share removed
     * from the screens is still pupils' work, and its freeze is what keeps it.
     *
     * @return list<CollaborativeDocumentShare>
     */
    public function findEditingOver(\DateTimeImmutable $now): array
    {
        /* @var list<CollaborativeDocumentShare> */
        return $this->createQueryBuilder('share')
            ->addSelect('copy', 'file')
            ->join('share.copies', 'copy')
            ->join('copy.officeFile', 'file')
            ->where('share.editableUntil IS NOT NULL')
            ->andWhere('share.editableUntil <= :now')
            ->andWhere('file.freezeRequestedAt IS NULL')
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult();
    }

    /**
     * Deleted shares whose copies have been kept their two years (§5, « Conservation »): what
     * app:purge-platform-activity finally removes. A share never frozen counts from its deletion.
     *
     * @return list<CollaborativeDocumentShare>
     */
    public function findPurgeable(\DateTimeImmutable $before): array
    {
        /* @var list<CollaborativeDocumentShare> */
        return $this->createQueryBuilder('share')
            ->where('share.deletedAt IS NOT NULL')
            ->andWhere('share.deletedAt < :before')
            ->andWhere('NOT EXISTS (SELECT c.id FROM App\Entity\CollaborativeDocumentCopy c JOIN c.officeFile f'
                .' WHERE c.share = share AND f.frozenAt IS NOT NULL AND f.frozenAt >= :before)')
            ->setParameter('before', $before)
            ->getQuery()
            ->getResult();
    }
}
