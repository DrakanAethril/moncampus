<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Wall;
use App\Entity\WallEvent;
use App\Enum\WallEventGroup;
use App\Enum\WallEventType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WallEvent>
 */
class WallEventRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WallEvent::class);
    }

    /** The last line about this field of this card, of this list, or of the wall itself. */
    public function findLastChange(Wall $wall, WallEventType $type, string $field, ?int $listId, ?int $cardId, \DateTimeImmutable $since): ?WallEvent
    {
        $qb = $this->createQueryBuilder('e')
            ->andWhere('e.wall = :wall AND e.type = :type AND e.field = :field AND e.createdAt >= :since')
            ->setParameter('wall', $wall)
            ->setParameter('type', $type)
            ->setParameter('field', $field)
            ->setParameter('since', $since)
            ->orderBy('e.createdAt', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->setMaxResults(1);
        // A card moves from list to list: its own id is what names it.
        if (null !== $cardId) {
            $qb->andWhere('e.cardId = :card')->setParameter('card', $cardId);
        } elseif (null !== $listId) {
            $qb->andWhere('e.cardId IS NULL AND e.listId = :list')->setParameter('list', $listId);
        } else {
            $qb->andWhere('e.cardId IS NULL AND e.listId IS NULL');
        }

        return $qb->getQuery()->getOneOrNullResult();
    }

    /** @return list<WallEvent> */
    public function findPage(Wall $wall, ?WallEventGroup $group, ?string $person, int $page, int $perPage): array
    {
        return $this->filtered($wall, $group, $person)
            ->addSelect('a')
            ->leftJoin('e.author', 'a')
            ->orderBy('e.createdAt', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage)
            ->getQuery()
            ->getResult();
    }

    public function countMatching(Wall $wall, ?WallEventGroup $group, ?string $person): int
    {
        return (int) $this->filtered($wall, $group, $person)->select('COUNT(e.id)')->getQuery()->getSingleScalarResult();
    }

    public function findFirst(Wall $wall): ?WallEvent
    {
        return $this->findOneBy(['wall' => $wall], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    /**
     * Everybody who appears in the history, as the filter names them: `u12` for an account, `g` and
     * the start of their token's hash for a visitor.
     *
     * @return array<string, string> key => name
     */
    public function findPeople(Wall $wall): array
    {
        /** @var list<array{author: ?int, guest: ?string, label: string}> $rows */
        $rows = $this->createQueryBuilder('e')
            ->select('IDENTITY(e.author) AS author, e.guestTokenHash AS guest, MAX(e.authorLabel) AS label')
            ->andWhere('e.wall = :wall')
            ->setParameter('wall', $wall)
            ->groupBy('e.author, e.guestTokenHash')
            ->getQuery()
            ->getArrayResult();

        $people = [];
        foreach ($rows as $row) {
            if (null !== $row['author']) {
                $people['u'.$row['author']] = $row['label'];
            } elseif (null !== $row['guest']) {
                $people['g'.substr($row['guest'], 0, 16)] = $row['label'];
            }
        }
        asort($people, \SORT_FLAG_CASE | \SORT_STRING);

        return $people;
    }

    /**
     * Which of these lines have been undone already.
     *
     * @param list<WallEvent> $events
     *
     * @return list<int>
     */
    public function findRestoredIds(array $events): array
    {
        if ([] === $events) {
            return [];
        }

        return array_map(intval(...), $this->createQueryBuilder('e')
            ->select('IDENTITY(e.restores)')
            ->andWhere('e.restores IN (:events)')
            ->setParameter('events', $events)
            ->getQuery()
            ->getSingleColumnResult());
    }

    /**
     * Every object of the bucket the history of this wall names.
     *
     * @return list<string>
     */
    public function findFileKeys(Wall $wall): array
    {
        /** @var list<array{fileKeys: list<string>}> $rows */
        $rows = $this->createQueryBuilder('e')->select('e.fileKeys AS fileKeys')->andWhere('e.wall = :wall')->setParameter('wall', $wall)->getQuery()->getArrayResult();

        return array_values(array_unique(array_merge(...array_column($rows, 'fileKeys'))));
    }

    private function filtered(Wall $wall, ?WallEventGroup $group, ?string $person): QueryBuilder
    {
        $qb = $this->createQueryBuilder('e')->andWhere('e.wall = :wall')->setParameter('wall', $wall);
        if (null !== $group) {
            $qb->andWhere('e.type IN (:types)')->setParameter('types', $group->types());
        }
        if (null !== $person && 1 === preg_match('/\Au(\d+)\z/', $person, $match)) {
            $qb->andWhere('e.author = :author')->setParameter('author', (int) $match[1]);
        } elseif (null !== $person && 1 === preg_match('/\Ag([0-9a-f]{16})\z/', $person, $match)) {
            $qb->andWhere('e.guestTokenHash LIKE :guest')->setParameter('guest', $match[1].'%');
        }

        return $qb;
    }
}
