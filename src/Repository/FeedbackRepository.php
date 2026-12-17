<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Feedback;
use App\Entity\Program;
use App\Entity\User;
use App\Enum\FeedbackAudience;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Feedback>
 */
class FeedbackRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Feedback::class);
    }

    public function findOneByPublicCode(string $code): ?Feedback
    {
        return $this->findOneBy(['publicCode' => strtoupper(trim($code))]);
    }

    /**
     * One's own feedbacks and the ones colleagues share, the latest period first - narrowed
     * to one class, or to the feedbacks of no class, by the list's filter.
     *
     * @return list<Feedback>
     */
    public function findForList(User $user, ?Program $program = null, bool $classless = false): array
    {
        $builder = $this->createQueryBuilder('feedback')
            ->addSelect('program', 'owner', 'colleague')
            ->leftJoin('feedback.program', 'program')
            ->join('feedback.owner', 'owner')
            ->leftJoin('feedback.sharedWith', 'colleague')
            ->where('feedback.owner = :user OR :user MEMBER OF feedback.sharedWith')
            ->setParameter('user', $user)
            ->orderBy('feedback.opensAt', 'DESC')
            ->addOrderBy('feedback.id', 'DESC');

        if ($classless) {
            $builder->andWhere('feedback.program IS NULL');
        } elseif (null !== $program) {
            $builder->andWhere('feedback.program = :program')->setParameter('program', $program);
        }

        /** @var list<Feedback> $feedbacks */
        $feedbacks = $builder->getQuery()->getResult();

        return $feedbacks;
    }

    /**
     * The feedbacks somebody works on - their own, and the ones shared with them - by who may answer
     * them, the latest period first: the ones reserved to that class, or - without one - the ones
     * open to whoever holds the link.
     *
     * @return list<Feedback>
     */
    public function findByReach(User $user, ?Program $reservedTo): array
    {
        $builder = $this->createQueryBuilder('feedback')
            ->where('feedback.owner = :user OR :user MEMBER OF feedback.sharedWith')
            ->andWhere('feedback.audience = :audience')
            ->setParameter('user', $user)
            ->setParameter('audience', null === $reservedTo ? FeedbackAudience::Everyone : FeedbackAudience::Program)
            ->orderBy('feedback.opensAt', 'DESC')
            ->addOrderBy('feedback.id', 'DESC');
        if (null !== $reservedTo) {
            $builder->andWhere('feedback.program = :program')->setParameter('program', $reservedTo);
        }

        /** @var list<Feedback> $feedbacks */
        $feedbacks = $builder->getQuery()->getResult();

        return $feedbacks;
    }

    /**
     * How many elements each of these asks.
     *
     * @param list<Feedback> $feedbacks
     *
     * @return array<int, int>
     */
    public function countElements(array $feedbacks): array
    {
        if ([] === $feedbacks) {
            return [];
        }

        /** @var list<array{id: int, total: int|string}> $rows */
        $rows = $this->createQueryBuilder('feedback')
            ->select('feedback.id AS id', 'COUNT(element.id) AS total')
            ->join('feedback.elements', 'element')
            ->where('feedback IN (:feedbacks)')
            ->setParameter('feedbacks', $feedbacks)
            ->groupBy('feedback.id')
            ->getQuery()
            ->getScalarResult();

        return array_map(intval(...), array_column($rows, 'total', 'id'));
    }

    /** Moves the revision the live screens compare, whatever else is being written, and gives it. */
    public function moveRevision(Feedback $feedback): int
    {
        $this->getEntityManager()->createQuery('UPDATE '.Feedback::class.' feedback SET feedback.revision = feedback.revision + 1 WHERE feedback.id = :id')
            ->setParameter('id', $feedback->getId())
            ->execute();

        return (int) $this->createQueryBuilder('feedback')
            ->select('feedback.revision')
            ->where('feedback.id = :id')
            ->setParameter('id', $feedback->getId())
            ->getQuery()
            ->getSingleScalarResult();
    }
}
