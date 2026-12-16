<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\Wall;
use App\Entity\WallGroup;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Wall>
 */
class WallRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ProgramRepository $programs)
    {
        parent::__construct($registry, Wall::class);
    }

    /**
     * « Mes murs », the last one worked on first.
     *
     * @return list<Wall>
     */
    public function findOwnedBy(User $owner): array
    {
        return $this->createQueryBuilder('w')
            ->andWhere('w.owner = :owner')
            ->setParameter('owner', $owner)
            ->orderBy('w.updatedAt', 'DESC')
            ->addOrderBy('w.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Every wall one of these people owns or is named on, with its owner and its members loaded -
     * the raw material of « Murs étudiants », which App\Service\Wall\StudentWallDirectory then
     * sorts into a class's two sections.
     *
     * @param list<User> $people
     *
     * @return list<Wall>
     */
    public function findInvolving(array $people): array
    {
        if ([] === $people) {
            return [];
        }

        /** @var list<array{id: int}> $rows */
        $rows = $this->createQueryBuilder('w')
            ->select('DISTINCT w.id AS id')
            ->leftJoin('w.members', 'm')
            ->andWhere('w.owner IN (:people) OR m IN (:people)')
            ->setParameter('people', $people)
            ->getQuery()
            ->getArrayResult();

        if ([] === $rows) {
            return [];
        }

        return $this->createQueryBuilder('w')
            ->addSelect('o', 'm')
            ->innerJoin('w.owner', 'o')
            ->leftJoin('w.members', 'm')
            ->andWhere('w.id IN (:ids)')
            ->setParameter('ids', array_column($rows, 'id'))
            ->orderBy('w.updatedAt', 'DESC')
            ->addOrderBy('w.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * « Partagés avec moi »: the walls somebody else owns and opened to this person - by name, or
     * through one of their classes, an Option or a group of it. The same doors
     * App\Service\Wall\WallReach reads - this is the listing, that is the rule, and every wall is
     * asked again when it is opened.
     *
     * @return list<Wall>
     */
    public function findSharedWith(User $user): array
    {
        $qb = $this->createQueryBuilder('w')
            ->addSelect('o')
            ->innerJoin('w.owner', 'o')
            ->andWhere('w.owner != :user')
            ->setParameter('user', $user)
            ->orderBy('w.updatedAt', 'DESC')
            ->addOrderBy('w.id', 'DESC');

        $doors = [':user MEMBER OF w.members'];
        $programIds = $this->programs->findIdsWithUserAsStudent($user);
        if ([] !== $programIds) {
            $doors[] = 'EXISTS (SELECT 1 FROM App\Entity\Program p WHERE p MEMBER OF w.programs AND p.id IN (:programIds))';
            $doors[] = 'EXISTS (SELECT 1 FROM App\Entity\WallOption wo, App\Entity\ProgramStudentOption pso WHERE wo.wall = w AND wo.program IN (:programIds) AND pso.program = wo.program AND pso.option = wo.option AND pso.student = :user)';
            $qb->setParameter('programIds', $programIds);

            $throughGroups = $this->idsThroughGroups($user, $programIds);
            if ([] !== $throughGroups) {
                $doors[] = 'w.id IN (:groupWallIds)';
                $qb->setParameter('groupWallIds', $throughGroups);
            }
        }
        $qb->andWhere(implode(' OR ', $doors));

        return $qb->getQuery()->getResult();
    }

    /**
     * The walls shared with a group this student is in. A lot keeps its groups in one JSON column,
     * so the membership is read here rather than asked of the database.
     *
     * @param list<int> $programIds
     *
     * @return list<int>
     */
    private function idsThroughGroups(User $user, array $programIds): array
    {
        /** @var list<WallGroup> $shared */
        $shared = $this->getEntityManager()->createQuery(
            'SELECT g, b FROM App\Entity\WallGroup g JOIN g.groupBatch b WHERE b.program IN (:programIds)',
        )->setParameter('programIds', $programIds)->getResult();

        $ids = [];
        foreach ($shared as $group) {
            if (\in_array($user->getId(), $group->getGroupBatch()->getGroups()[$group->getGroupIndex()] ?? [], true)) {
                $ids[] = (int) $group->getWall()->getId();
            }
        }

        return array_values(array_unique($ids));
    }
}
