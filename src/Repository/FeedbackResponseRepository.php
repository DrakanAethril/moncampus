<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Feedback;
use App\Entity\FeedbackAnswer;
use App\Entity\FeedbackGuestPass;
use App\Entity\FeedbackParticipation;
use App\Entity\FeedbackResponse;
use App\Entity\User;
use App\Service\Feedback\FeedbackResults;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FeedbackResponse>
 *
 * @phpstan-import-type FeedbackAnswerRow from FeedbackResults
 */
class FeedbackResponseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FeedbackResponse::class);
    }

    public function countFor(Feedback $feedback): int
    {
        return $this->count(['feedback' => $feedback]);
    }

    public function hasAny(Feedback $feedback): bool
    {
        return null !== $feedback->getId() && null !== $this->findOneBy(['feedback' => $feedback]);
    }

    /**
     * @param list<Feedback> $feedbacks
     *
     * @return array<int, int> by feedback id; one without a response is absent
     */
    public function countByFeedback(array $feedbacks): array
    {
        if ([] === $feedbacks) {
            return [];
        }

        /** @var list<array{id: int, total: int|string}> $rows */
        $rows = $this->createQueryBuilder('response')
            ->select('IDENTITY(response.feedback) AS id', 'COUNT(response.id) AS total')
            ->where('response.feedback IN (:feedbacks)')
            ->setParameter('feedbacks', $feedbacks)
            ->groupBy('response.feedback')
            ->getQuery()
            ->getScalarResult();

        return array_map(intval(...), array_column($rows, 'total', 'id'));
    }

    public function isRecorded(Feedback $feedback, string $submissionKey): bool
    {
        return null !== $this->findOneBy(['feedback' => $feedback, 'submissionKey' => $submissionKey]);
    }

    public function hasPass(Feedback $feedback, string $tokenHash): bool
    {
        return null !== $this->getEntityManager()->find(FeedbackGuestPass::class, ['feedback' => $feedback, 'tokenHash' => $tokenHash]);
    }

    public function hasParticipated(Feedback $feedback, User $user): bool
    {
        return null !== $this->getEntityManager()->find(FeedbackParticipation::class, ['feedback' => $feedback, 'user' => $user]);
    }

    /**
     * Every answer of a feedback, as the plain rows FeedbackResults and the exports read - in the
     * random order of the responses, never the one they came in.
     *
     * @return list<FeedbackAnswerRow>
     */
    public function findAnswerRows(Feedback $feedback): array
    {
        /** @var list<FeedbackAnswerRow> $rows */
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('answer.id AS id', 'IDENTITY(answer.element) AS elementId', 'response.displayKey AS displayKey', 'answer.number AS number', 'answer.text AS text', 'answer.picks AS picks', 'answer.hidden AS masked')
            ->from(FeedbackAnswer::class, 'answer')
            ->join('answer.response', 'response')
            ->where('response.feedback = :feedback')
            ->setParameter('feedback', $feedback)
            ->orderBy('response.displayKey', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): array => ['elementId' => (int) $row['elementId']] + $row, $rows);
    }

    /** @return list<array{displayKey: string, answeredOn: \DateTimeImmutable}> in the random order */
    public function findResponseRows(Feedback $feedback): array
    {
        /** @var list<array{displayKey: string, answeredOn: \DateTimeImmutable}> $rows */
        $rows = $this->createQueryBuilder('response')
            ->select('response.displayKey AS displayKey', 'response.answeredOn AS answeredOn')
            ->where('response.feedback = :feedback')
            ->setParameter('feedback', $feedback)
            ->orderBy('response.displayKey', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return $rows;
    }
}
