<?php

declare(strict_types=1);

namespace App\Service\Feedback;

use App\Entity\Feedback;
use App\Entity\FeedbackAnswer;
use App\Entity\FeedbackGuestPass;
use App\Entity\FeedbackResponse;
use App\Entity\User;
use App\Enum\FeedbackStatus;
use App\Repository\FeedbackResponseRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The only door an answer is recorded by. In one transaction: « this browser » or « this student has
 * answered », then the answers - two facts nothing in the database links
 * (design/validated/feedback.md §6). Either both are written or neither is.
 *
 * The first of the two is a plain INSERT on a key made of the pair, which is what refuses the second
 * of two sends arriving together; a refused flush() would have closed the entity manager instead.
 */
class FeedbackRecorder
{
    public function __construct(
        private readonly FeedbackResponseReader $reader,
        private readonly FeedbackResponseRepository $responses,
        private readonly FeedbackLiveNotifier $notifier,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * What keeps this person from answering now, or null. `Closed` is the screens' answer: the
     * recording itself leaves its ten minutes of grace.
     *
     * @param string|null $tokenHash of the cookie this browser carries for the feedback
     */
    public function refusalFor(Feedback $feedback, ?User $user, ?string $tokenHash, \DateTimeImmutable $now): ?FeedbackRefusal
    {
        return match (true) {
            $this->hasAnswered($feedback, $user, $tokenHash) => FeedbackRefusal::AlreadyAnswered,
            FeedbackStatus::Scheduled === $feedback->statusAt($now) => FeedbackRefusal::NotOpen,
            FeedbackStatus::Closed === $feedback->statusAt($now) => FeedbackRefusal::Closed,
            default => $this->personRefusal($feedback, $user),
        };
    }

    /**
     * @param string                  $submissionKey drawn by the page: the same one twice is one response
     * @param array<array-key, mixed> $answers       see FeedbackResponseReader
     *
     * @throws FeedbackResponseRefused nothing was recorded
     */
    public function record(Feedback $feedback, ?User $user, ?string $tokenHash, string $submissionKey, array $answers, \DateTimeImmutable $now): void
    {
        if (1 !== preg_match('/^[0-9a-f-]{32,36}$/', $submissionKey)) {
            throw new FeedbackResponseRefused(FeedbackRefusal::Impossible, 'The submission key is not one.');
        }

        // Sent again because the answer to the first one was lost on the way: it is recorded.
        // The browser that never received its cookie is handed another one, so it needs its own pass.
        if ($this->responses->isRecorded($feedback, $submissionKey)) {
            if (!$feedback->isReservedToProgram() && null !== $tokenHash && !$this->responses->hasPass($feedback, $tokenHash)) {
                $this->entityManager->persist(new FeedbackGuestPass($feedback, $tokenHash));
                $this->entityManager->flush();
            }

            return;
        }

        if ($this->hasAnswered($feedback, $user, $tokenHash)) {
            throw new FeedbackResponseRefused(FeedbackRefusal::AlreadyAnswered);
        }
        if (!FeedbackSchedule::takesAnswers($feedback->getOpensAt(), $feedback->getClosesAt(), $now)) {
            throw new FeedbackResponseRefused($now < $feedback->getOpensAt() ? FeedbackRefusal::NotOpen : FeedbackRefusal::Closed);
        }
        $refusal = $this->personRefusal($feedback, $user);
        if (null !== $refusal) {
            throw new FeedbackResponseRefused($refusal);
        }

        $given = $this->reader->read($feedback->getElements(), $answers);

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            if ($feedback->isReservedToProgram()) {
                $connection->insert('feedback_participation', ['feedback_id' => $feedback->getId(), 'user_id' => $user?->getId()]);
            } elseif (null !== $tokenHash) {
                $connection->insert('feedback_guest_pass', ['feedback_id' => $feedback->getId(), 'token_hash' => $tokenHash]);
            }

            $response = new FeedbackResponse($feedback, $submissionKey, $now->setTime(0, 0));
            $this->entityManager->persist($response);
            foreach ($given as $answer) {
                $this->entityManager->persist(new FeedbackAnswer($response, $answer->element, $answer->number, $answer->text, $answer->picks));
            }
            $this->entityManager->flush();
            $connection->commit();
        } catch (UniqueConstraintViolationException) {
            $connection->rollBack();

            throw new FeedbackResponseRefused(FeedbackRefusal::AlreadyAnswered);
        } catch (\Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }

        $this->notifier->publish($feedback);
    }

    private function hasAnswered(Feedback $feedback, ?User $user, ?string $tokenHash): bool
    {
        if ($feedback->isReservedToProgram()) {
            return null !== $user && $this->responses->hasParticipated($feedback, $user);
        }

        return null !== $tokenHash && $this->responses->hasPass($feedback, $tokenHash);
    }

    /** A feedback reserved to a class: its students as they are today, signed in. */
    private function personRefusal(Feedback $feedback, ?User $user): ?FeedbackRefusal
    {
        if (!$feedback->isReservedToProgram()) {
            return null;
        }
        if (null === $user) {
            return FeedbackRefusal::SignInNeeded;
        }

        return true === $feedback->getProgram()?->getStudents()->contains($user) ? null : FeedbackRefusal::NotInProgram;
    }
}
