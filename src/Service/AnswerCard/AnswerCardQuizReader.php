<?php

declare(strict_types=1);

namespace App\Service\AnswerCard;

use App\Entity\QuizQuestion;
use App\Entity\QuizTemplate;
use App\Entity\User;
use App\Enum\QuestionType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * What of a library quiz a paper card can answer: a card has four sides, so a question with one right
 * proposition among two to four. The rest is left out, and counted for the teacher.
 */
final readonly class AnswerCardQuizReader
{
    private const array TYPES = [QuestionType::Qcm, QuestionType::VraiFaux, QuestionType::Image];

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public static function isPlayable(QuestionType $type, int $answers, int $rightAnswers): bool
    {
        return \in_array($type, self::TYPES, true) && $answers >= 2 && $answers <= \strlen(AnswerCardDeck::LETTERS) && 1 === $rightAnswers;
    }

    /** @return list<QuizQuestion> */
    public function playableQuestions(QuizTemplate $template): array
    {
        return array_values(array_filter($template->getQuestions()->toArray(), static function (QuizQuestion $question): bool {
            $answers = $question->getAnswers()->toArray();

            return self::isPlayable($question->getType(), \count($answers), \count(array_filter($answers, static fn ($answer): bool => $answer->isCorrect())));
        }));
    }

    /**
     * Of each quiz of a library, how many questions a card can answer and how many there are.
     *
     * @return array<int, array{playable: int, total: int}> by quiz id; a quiz with no question is absent
     */
    public function countsFor(User $teacher): array
    {
        /** @var list<array{template: int|string, type: QuestionType, answers: int|string, rightAnswers: int|string|null}> $rows */
        $rows = $this->entityManager->createQuery(<<<'DQL'
            SELECT IDENTITY(q.quizTemplate) AS template, q.type AS type, COUNT(a.id) AS answers, SUM(CASE WHEN a.isCorrect = true THEN 1 ELSE 0 END) AS rightAnswers
            FROM App\Entity\QuizQuestion q
            JOIN q.quizTemplate t
            LEFT JOIN q.answers a
            WHERE t.teacher = :teacher
            GROUP BY q.id, q.quizTemplate, q.type
            DQL)
            ->setParameter('teacher', $teacher)
            ->getResult();

        $counts = [];
        foreach ($rows as $row) {
            $id = (int) $row['template'];
            $counts[$id] ??= ['playable' => 0, 'total' => 0];
            ++$counts[$id]['total'];
            if (self::isPlayable($row['type'], (int) $row['answers'], (int) $row['rightAnswers'])) {
                ++$counts[$id]['playable'];
            }
        }

        return $counts;
    }
}
