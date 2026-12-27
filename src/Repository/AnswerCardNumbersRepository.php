<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AnswerCardNumbers;
use App\Entity\GroupBatch;
use App\Entity\Program;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AnswerCardNumbers>
 */
class AnswerCardNumbersRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AnswerCardNumbers::class);
    }

    public function findFor(User $owner, Program $program, ?GroupBatch $batch): ?AnswerCardNumbers
    {
        // The oldest one wins, should two tabs have written the first at the same instant.
        return $this->findOneBy(['owner' => $owner, 'program' => $program, 'batch' => $batch], ['id' => 'ASC']);
    }
}
