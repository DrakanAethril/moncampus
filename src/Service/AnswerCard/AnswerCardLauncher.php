<?php

declare(strict_types=1);

namespace App\Service\AnswerCard;

use App\Entity\AnswerCardQuestion;
use App\Entity\AnswerCardSession;
use App\Entity\GroupBatch;
use App\Entity\Program;
use App\Entity\QuizTemplate;
use App\Entity\User;
use App\Enum\AnswerCardMode;
use App\Repository\AnswerCardSessionRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Starts a session: who holds which card is frozen in it, a quiz's questions are copied into it. One
 * session runs at a time per teacher - launching another ends the one left open.
 */
final readonly class AnswerCardLauncher
{
    /** The answers a flash question may offer; empty texts show the letters alone. */
    public const array FLASH_OPTIONS = [
        '4' => ['', '', '', ''],
        '3' => ['', '', ''],
        '2' => ['', ''],
        'tf' => ['Vrai', 'Faux'],
    ];

    public function __construct(
        private AnswerCardAssignments $assignments,
        private AnswerCardQuizReader $quizReader,
        private AnswerCardRunner $runner,
        private AnswerCardSessionRepository $sessions,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param callable(AnswerCardSession): mixed $prepare the grading settings, set before it is written
     *
     * @throws AnswerCardLaunchException when there is nobody to answer, or nothing to ask
     */
    public function flash(User $owner, Program $program, ?GroupBatch $batch, string $statement, string $options, callable $prepare): AnswerCardSession
    {
        $session = $this->session($owner, $program, $batch, AnswerCardMode::Flash, '');
        $session->addQuestion(new AnswerCardQuestion($session, 0, mb_substr(trim($statement), 0, 300), self::FLASH_OPTIONS[$options] ?? self::FLASH_OPTIONS['4']));

        return $this->start($session, $prepare);
    }

    /**
     * @param callable(AnswerCardSession): mixed $prepare
     *
     * @throws AnswerCardLaunchException
     */
    public function quiz(User $owner, Program $program, ?GroupBatch $batch, QuizTemplate $template, callable $prepare): AnswerCardSession
    {
        $questions = $this->quizReader->playableQuestions($template);
        if ([] === $questions) {
            throw new AnswerCardLaunchException('answerCardNoPlayableQuestionError');
        }

        $session = $this->session($owner, $program, $batch, AnswerCardMode::Quiz, (string) $template->getName());
        foreach ($questions as $position => $question) {
            $texts = [];
            $right = null;
            foreach (array_values($question->getAnswers()->toArray()) as $rank => $answer) {
                $texts[] = (string) $answer->getLabel();
                $right = $answer->isCorrect() ? $rank : $right;
            }
            $session->addQuestion((new AnswerCardQuestion($session, $position, (string) $question->getLabel(), $texts, $question->getImageStorageKey()))->setCorrectOption($right));
        }

        return $this->start($session, $prepare);
    }

    private function session(User $owner, Program $program, ?GroupBatch $batch, AnswerCardMode $mode, string $title): AnswerCardSession
    {
        $units = $this->assignments->units($owner, $program, $batch);
        if ([] === $units) {
            throw new AnswerCardLaunchException('answerCardNobodyError');
        }
        if (AnswerCardAssignments::overflows(\count($units))) {
            throw new AnswerCardLaunchException('answerCardTooManyError');
        }
        $this->assignments->settle($owner, $program, $batch, $units);

        return (new AnswerCardSession($owner, $program, $mode, mb_substr($title, 0, 255), array_map(static fn (AnswerCardUnit $unit): array => [
            'card' => $unit->card,
            'group' => $unit->group,
            'students' => array_map(static fn (User $student): int => (int) $student->getId(), $unit->students),
        ], $units)))->setBatchName($batch?->getName());
    }

    /** @param callable(AnswerCardSession): mixed $prepare */
    private function start(AnswerCardSession $session, callable $prepare): AnswerCardSession
    {
        $prepare($session);
        $open = $this->sessions->findRunningFor($session->getOwner());
        if (null !== $open) {
            $this->runner->end($open);
        }
        $this->entityManager->persist($session);
        $this->entityManager->flush();

        return $session;
    }
}
