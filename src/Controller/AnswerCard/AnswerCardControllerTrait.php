<?php

declare(strict_types=1);

namespace App\Controller\AnswerCard;

use App\Entity\AnswerCardSession;
use App\Entity\GroupBatch;
use App\Entity\Program;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\AnswerCardCountedVote;
use App\Enum\AnswerCardMissedCard;
use App\Repository\AnswerCardSessionRepository;
use App\Repository\GroupBatchRepository;
use App\Security\Voter\AnswerCardSessionVoter;
use App\Service\AnswerCard\AnswerCardGrading;
use App\Service\PostValue;
use Symfony\Component\HttpFoundation\Request;

/** What the answer-card screens share. Somebody else's session answers 404: for them it does not exist. */
trait AnswerCardControllerTrait
{
    private const string CSRF_TOKEN_ID = 'answer_card';

    private function findSession(int $id, AnswerCardSessionRepository $sessions): AnswerCardSession
    {
        $session = $sessions->find($id);
        if (null === $session || !$this->isGranted(AnswerCardSessionVoter::OWN, $session)) {
            throw $this->createNotFoundException();
        }

        return $session;
    }

    private function assertToken(?string $token): void
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $token)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    /** The named lot among those this teacher may read on this class; 404 for any other. */
    private function findBatch(GroupBatchRepository $batches, User $user, Program $program, ?int $id): ?GroupBatch
    {
        if (null === $id || $id <= 0) {
            return null;
        }
        foreach ($batches->findAllReadableForTeacherAndPrograms($user, [$program]) as $batch) {
            if ($batch->getId() === $id) {
                return $batch;
            }
        }

        throw $this->createNotFoundException();
    }

    /** @param list<Topic> $topics those this teacher holds in the class: any other is no topic at all */
    private function readGrading(Request $request, array $topics): AnswerCardGrading
    {
        $topicId = PostValue::int($request, 'topic');
        $topic = null;
        foreach ($topics as $candidate) {
            $topic = $candidate->getId() === $topicId ? $candidate : $topic;
        }

        return new AnswerCardGrading(
            $topic,
            PostValue::float($request, 'scale', AnswerCardSession::DEFAULT_SCALE),
            PostValue::float($request, 'coefficient', AnswerCardSession::DEFAULT_COEFFICIENT),
            AnswerCardCountedVote::tryFrom(PostValue::string($request, 'countedVote')) ?? AnswerCardCountedVote::First,
            AnswerCardMissedCard::tryFrom(PostValue::string($request, 'missedCard')) ?? AnswerCardMissedCard::Wrong,
        );
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }
}
