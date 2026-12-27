<?php

declare(strict_types=1);

namespace App\Service\AnswerCard;

use App\Entity\AnswerCardQuestion;
use App\Entity\AnswerCardSession;
use App\Enum\AnswerCardMode;
use App\Enum\AnswerCardPhase;
use App\Service\JsonRequestPayload;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

/**
 * Everything that moves a running session: the phone's buttons, the projected page's, and the cards
 * the camera reads (design/validated/answer-cards.md).
 *
 * Both screens act on the same session, sometimes on a picture of it a second old. So each gesture
 * runs under a lock on the session's row and **names the question and the vote it was made on**: one
 * that comes too late, or twice, changes nothing and simply gets the present state back.
 */
class AnswerCardRunner
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AnswerCardLive $live,
    ) {
    }

    /** Whether anything changed. An action nobody knows changes nothing. */
    public function act(AnswerCardSession $session, string $action, JsonRequestPayload $payload): bool
    {
        return $this->locked($session, function () use ($session, $action, $payload): bool {
            if (!$session->isRunning() || $payload->int('position') !== $session->getPosition() || $payload->int('round') !== $session->getRound()) {
                return false;
            }

            return match ($action) {
                'scan' => $this->scan($session),
                'read' => $this->read($session, $payload),
                'stop' => $this->stop($session),
                'absent' => $this->setAbsent($session, $payload->int('unit'), $payload->bool('absent')),
                'options' => $this->setOptions($session, $payload->string('options')),
                'known' => $this->setKnown($session, $payload->int('option')),
                'spread', 'answer', 'names' => $this->show($session, $action, $payload->bool('on')),
                'call' => $this->call($session, $payload->string('who')),
                'revote' => $this->revote($session),
                'next' => $this->next($session),
                'end' => $this->finish($session),
                default => false,
            };
        });
    }

    public function end(AnswerCardSession $session): void
    {
        $this->locked($session, fn (): bool => $session->isRunning() && $this->finish($session));
    }

    private function scan(AnswerCardSession $session): bool
    {
        if (AnswerCardPhase::Scan === $session->getPhase() || [] === $this->unread($session)) {
            return false;
        }
        $question = $session->currentQuestion();
        if (null === $question->votesOf($session->getRound())) {
            $question->setVotes($session->getRound(), []);
        }
        $session->setPhase(AnswerCardPhase::Scan)->setShowSpread(false)->call(null, null);

        return true;
    }

    private function read(AnswerCardSession $session, JsonRequestPayload $payload): bool
    {
        if (AnswerCardPhase::Scan !== $session->getPhase()) {
            return false;
        }

        $question = $session->currentQuestion();
        $votes = $question->votesOf($session->getRound()) ?? [];
        $before = $votes;
        $unitByCard = array_flip(array_column($session->getUnits(), 'card'));
        foreach ($payload->objects('reads') as $read) {
            $unit = $unitByCard[$read->int('card') ?? 0] ?? null;
            $option = $read->int('option');
            // A side with no answer on it, or the card of another class: nobody's vote.
            if (null === $unit || null === $option || $option < 0 || $option >= \count($question->getOptions())) {
                continue;
            }
            $votes[$unit] = $option;
            // Somebody said absent who raises their card has arrived.
            $session->setAbsent($unit, false);
        }
        if ($votes === $before) {
            return false;
        }
        $question->setVotes($session->getRound(), $votes);
        $this->closeWhenComplete($session);

        return true;
    }

    private function stop(AnswerCardSession $session): bool
    {
        if (AnswerCardPhase::Scan !== $session->getPhase()) {
            return false;
        }
        // Not one card read: there is nothing to show, the question is still being asked.
        if ([] === $session->currentQuestion()->votesOf($session->getRound())) {
            $session->setPhase(AnswerCardPhase::Ask);
        } else {
            $this->close($session);
        }

        return true;
    }

    private function setAbsent(AnswerCardSession $session, ?int $unit, bool $absent): bool
    {
        if (null === $unit || !isset($session->getUnits()[$unit]) || $session->isAbsent($unit) === $absent) {
            return false;
        }
        $session->setAbsent($unit, $absent);
        $this->closeWhenComplete($session);

        return true;
    }

    private function setOptions(AnswerCardSession $session, string $options): bool
    {
        if (AnswerCardMode::Flash !== $session->getMode() || AnswerCardPhase::Ask !== $session->getPhase() || $session->getRound() > 0 || !isset(AnswerCardLauncher::FLASH_OPTIONS[$options])) {
            return false;
        }
        $session->currentQuestion()->setOptions(AnswerCardLauncher::FLASH_OPTIONS[$options]);

        return true;
    }

    private function setKnown(AnswerCardSession $session, ?int $option): bool
    {
        $question = $session->currentQuestion();
        if (AnswerCardMode::Flash !== $session->getMode() || null === $option || $option < 0 || $option >= \count($question->getOptions())) {
            return false;
        }
        $question->setCorrectOption($option);

        return true;
    }

    /** What the class sees on the projected screen. */
    private function show(AnswerCardSession $session, string $what, bool $on): bool
    {
        if ('names' === $what) {
            $session->setShowNames($on);

            return true;
        }
        if (AnswerCardPhase::Done !== $session->getPhase()) {
            return false;
        }
        if ('spread' === $what) {
            $session->setShowSpread($on);

            return true;
        }
        if (null === $session->currentQuestion()->getCorrectOption()) {
            return false;
        }
        $session->setShowAnswer($on);

        return true;
    }

    /** Draws somebody whose card was read, never the same twice in a row while there is another. */
    private function call(AnswerCardSession $session, string $who): bool
    {
        $question = $session->currentQuestion();
        $right = $question->getCorrectOption();
        if (AnswerCardPhase::Done !== $session->getPhase() || ('any' !== $who && null === $right)) {
            return false;
        }

        $candidates = [];
        foreach ($question->votesOf($session->getRound()) ?? [] as $unit => $vote) {
            if ($unit !== $session->getCalledUnit() && ('any' === $who || ($vote === $right) === ('right' === $who))) {
                $candidates[] = $unit;
            }
        }
        if ([] === $candidates) {
            return false;
        }
        $unit = $candidates[array_rand($candidates)];
        $students = $session->getUnits()[$unit]['students'];
        $session->call($unit, $students[array_rand($students)]);

        return true;
    }

    private function revote(AnswerCardSession $session): bool
    {
        // Once the right answer is on the board, a second vote would only copy it.
        if (AnswerCardPhase::Done !== $session->getPhase() || $session->getRound() > 0 || $session->isShowingAnswer()) {
            return false;
        }
        $session->setRound(1);
        $this->ask($session);

        return true;
    }

    private function next(AnswerCardSession $session): bool
    {
        if (AnswerCardPhase::Scan === $session->getPhase()) {
            return false;
        }
        $current = $session->currentQuestion()->forgetEmptySecondVote();
        $position = $session->getPosition() + 1;
        if (AnswerCardMode::Flash === $session->getMode()) {
            // A question nobody answered is asked again rather than followed by another.
            if ([] === $current->getFirstVotes()) {
                return false;
            }
            $session->addQuestion(new AnswerCardQuestion($session, $position, '', $current->getOptions()));
        } elseif ($position >= \count($session->getQuestions())) {
            return false;
        }
        $session->setPosition($position)->setRound(0);
        $this->ask($session);

        return true;
    }

    /** Keeps what was voted on; a session nobody answered leaves no trace. */
    private function finish(AnswerCardSession $session): bool
    {
        foreach ($session->getQuestions() as $question) {
            $question->forgetEmptySecondVote();
            if ([] === $question->getFirstVotes()) {
                $session->removeQuestion($question);
            }
        }
        $session->setPhase(AnswerCardPhase::Done)->call(null, null)->setEndedAt(new \DateTimeImmutable());
        if ([] === $session->getQuestions()) {
            $this->entityManager->remove($session);
        }

        return true;
    }

    private function ask(AnswerCardSession $session): void
    {
        $session->setPhase(AnswerCardPhase::Ask)->setShowSpread(false)->setShowAnswer(false)->call(null, null);
    }

    private function close(AnswerCardSession $session): void
    {
        // A second vote is there to be compared with the first: both are shown at once.
        $session->setPhase(AnswerCardPhase::Done)->setShowSpread(1 === $session->getRound());
    }

    private function closeWhenComplete(AnswerCardSession $session): void
    {
        if (AnswerCardPhase::Scan === $session->getPhase() && [] === $this->unread($session) && [] !== $session->currentQuestion()->votesOf($session->getRound())) {
            $this->close($session);
        }
    }

    /** @return list<int> the units expected whose card was not read yet */
    private function unread(AnswerCardSession $session): array
    {
        $votes = $session->currentQuestion()->votesOf($session->getRound()) ?? [];

        return array_values(array_filter(
            array_keys($session->getUnits()),
            static fn (int $unit): bool => !isset($votes[$unit]) && !$session->isAbsent($unit),
        ));
    }

    /** @param callable(): bool $change */
    private function locked(AnswerCardSession $session, callable $change): bool
    {
        // Not wrapInTransaction(): it closes the entity manager on any exception.
        $connection = $this->entityManager->getConnection();
        $id = (int) $session->getId();
        $connection->beginTransaction();
        try {
            $this->entityManager->refresh($session, LockMode::PESSIMISTIC_WRITE);
            // The votes too: another request may have written some while this one waited for the lock.
            $this->entityManager->createQuery('SELECT q FROM App\Entity\AnswerCardQuestion q WHERE q.session = :session')
                ->setParameter('session', $session)
                ->setHint(Query::HINT_REFRESH, true)
                ->getResult();
            $changed = $change();
            if ($changed) {
                $session->moveRevision();
                $this->entityManager->flush();
            }
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }
        if ($changed) {
            $this->live->publish($id, $session->getRevision());
        }

        return $changed;
    }
}
