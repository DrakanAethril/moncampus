<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\Wall;
use App\Entity\WallCard;
use App\Entity\WallComment;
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

    public function findOneByPublicCode(string $code): ?Wall
    {
        return $this->findOneBy(['publicCode' => strtoupper($code)]);
    }

    /**
     * The names already signed on this wall - cards and comments, accounts and visitors - that a
     * new visitor may not take as their pseudonym; what this visitor wrote themselves apart.
     *
     * @return list<string>
     */
    public function findAuthorNames(Wall $wall, string $exceptGuestHash): array
    {
        $names = ['u'.$wall->getOwner()->getId() => [$wall->getOwner()->getDisplayName(), $wall->getOwner()->getShortDisplayName()]];
        foreach (['SELECT x, a FROM App\Entity\WallCard x JOIN x.list l LEFT JOIN x.author a WHERE l.wall = :wall', 'SELECT x, a FROM App\Entity\WallComment x JOIN x.card c JOIN c.list l LEFT JOIN x.author a WHERE l.wall = :wall'] as $dql) {
            /** @var list<WallCard|WallComment> $written */
            $written = $this->getEntityManager()->createQuery($dql)->setParameter('wall', $wall)->getResult();
            foreach ($written as $each) {
                $author = $each->getAuthor();
                if (null !== $author) {
                    $names['u'.$author->getId()] = [$author->getDisplayName(), $author->getShortDisplayName()];
                } elseif (null !== $each->getGuestName() && $each->getGuestTokenHash() !== $exceptGuestHash) {
                    $names['g'.$each->getGuestName()] = [$each->getGuestName()];
                }
            }
        }

        return array_values(array_filter(array_merge(...array_values($names)), static fn (?string $name): bool => null !== $name));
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
