<?php

declare(strict_types=1);

namespace App\Service\AnswerCard;

use App\Entity\AnswerCardQuestion;
use App\Enum\AnswerCardCountedVote;
use App\Enum\AnswerCardMissedCard;

/**
 * The arithmetic of the cards, for the screens, the CSV and the marks alike
 * (design/validated/answer-cards.md). A question whose right answer nobody gave never counts.
 */
final class AnswerCardScore
{
    /**
     * The vote a question is judged on. « Le dernier vote » is the second one when the card was read
     * again, the first otherwise: somebody missed by the camera has not taken their answer back.
     */
    public static function countedVote(AnswerCardQuestion $question, int $unit, AnswerCardCountedVote $counted): ?int
    {
        $first = $question->getFirstVotes()[$unit] ?? null;

        return AnswerCardCountedVote::Last === $counted ? $question->getSecondVotes()[$unit] ?? $first : $first;
    }

    /**
     * @param list<AnswerCardQuestion> $questions
     *
     * @return array{right: int, read: int, counted: int} right answers, cards read, and out of how many
     */
    public static function of(array $questions, int $unit, AnswerCardCountedVote $counted, AnswerCardMissedCard $missed): array
    {
        $right = $read = $total = 0;
        foreach ($questions as $question) {
            if (null === $question->getCorrectOption()) {
                continue;
            }
            ++$total;
            $vote = self::countedVote($question, $unit, $counted);
            if (null !== $vote) {
                ++$read;
                $right += $vote === $question->getCorrectOption() ? 1 : 0;
            }
        }

        return ['right' => $right, 'read' => $read, 'counted' => AnswerCardMissedCard::Ignored === $missed ? $read : $total];
    }

    /** The share of right answers among the cards read, in percent; null when nothing says so. */
    public static function rate(AnswerCardQuestion $question, int $round): ?int
    {
        $votes = $question->votesOf($round);
        if (null === $question->getCorrectOption() || null === $votes || [] === $votes) {
            return null;
        }

        return (int) round(100 * \count(array_keys($votes, $question->getCorrectOption(), true)) / \count($votes));
    }

    /**
     * How many cards chose each option.
     *
     * @param array<int, int> $votes
     *
     * @return list<int>
     */
    public static function tally(array $votes, int $options): array
    {
        $tally = array_fill(0, $options, 0);
        foreach ($votes as $vote) {
            if (isset($tally[$vote])) {
                ++$tally[$vote];
            }
        }

        return $tally;
    }

    /**
     * The class's success at the first vote, and at the end: the mean of the questions' rates.
     *
     * @param list<AnswerCardQuestion> $questions
     *
     * @return array{first: int, last: int}|null null when no question has a right answer
     */
    public static function overall(array $questions): ?array
    {
        $first = $last = [];
        foreach ($questions as $question) {
            $rate = self::rate($question, 0);
            if (null !== $rate) {
                $first[] = $rate;
                $last[] = self::rate($question, 1) ?? $rate;
            }
        }

        return [] === $first ? null : [
            'first' => (int) round(array_sum($first) / \count($first)),
            'last' => (int) round(array_sum($last) / \count($last)),
        ];
    }

    /** @param list<AnswerCardQuestion> $questions */
    public static function votedTwice(array $questions): bool
    {
        return [] !== array_filter($questions, static fn (AnswerCardQuestion $question): bool => null !== $question->getSecondVotes());
    }
}
