<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AnswerCardSession;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AnswerCardSession>
 */
class AnswerCardSessionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AnswerCardSession::class);
    }

    public function findRunningFor(User $owner): ?AnswerCardSession
    {
        return $this->findOneBy(['owner' => $owner, 'endedAt' => null], ['startedAt' => 'DESC', 'id' => 'DESC']);
    }

    /** @return list<AnswerCardSession> the history, last one first, its questions loaded with it */
    public function findEndedFor(User $owner): array
    {
        return $this->createQueryBuilder('s')
            ->select('s', 'q', 'p')
            ->innerJoin('s.program', 'p')
            ->leftJoin('s.questions', 'q')
            ->where('s.owner = :owner')
            ->andWhere('s.endedAt IS NOT NULL')
            ->setParameter('owner', $owner)
            ->orderBy('s.startedAt', 'DESC')
            ->addOrderBy('s.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function countOfFinishedYears(\DateTimeImmutable $today): int
    {
        return \count($this->idsOfFinishedYears($today));
    }

    /** The questions and their votes go with it, by the foreign key; the marks are elsewhere. */
    public function deleteOfFinishedYears(\DateTimeImmutable $today): int
    {
        $ids = $this->idsOfFinishedYears($today);

        return [] === $ids ? 0 : (int) $this->getEntityManager()
            ->createQuery('DELETE FROM App\Entity\AnswerCardSession s WHERE s.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->execute();
    }

    /** @return list<int> */
    private function idsOfFinishedYears(\DateTimeImmutable $today): array
    {
        /** @var list<int> $ids */
        $ids = $this->createQueryBuilder('s')
            ->select('s.id')
            ->innerJoin('s.program', 'p')
            ->innerJoin('p.schoolYear', 'y')
            ->where('y.endDate < :today')
            ->setParameter('today', $today->setTime(0, 0))
            ->getQuery()
            ->getSingleColumnResult();

        return $ids;
    }
}
