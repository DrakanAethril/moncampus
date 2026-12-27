<?php

declare(strict_types=1);

namespace App\Service\AnswerCard;

use App\Entity\AnswerCardSession;
use App\Entity\User;
use App\Enum\AnswerCardMode;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Reads a running session for its screens: who was read, how the answers spread, who is called. */
final readonly class AnswerCardBoard
{
    public function __construct(
        private AnswerCardRoster $roster,
        private TranslatorInterface $translator,
    ) {
    }

    public function view(AnswerCardSession $session): AnswerCardView
    {
        $question = $session->currentQuestion();
        $students = $this->roster->students($session);
        $votes = $question->votesOf($session->getRound()) ?? [];
        $first = $question->getFirstVotes();

        $units = [];
        foreach ($session->getUnits() as $rank => $row) {
            $names = array_map(AnswerCardRoster::shortName(...), $this->pick($students, $row['students']));
            $units[] = [
                'rank' => $rank,
                'label' => $this->label($row['group'], $names),
                'members' => null === $row['group'] ? '' : implode(', ', $names),
                'card' => $row['card'],
                'state' => isset($votes[$rank]) ? 'read' : ($session->isAbsent($rank) ? 'absent' : 'waiting'),
            ];
        }

        $texts = $question->getOptions();
        $tally = AnswerCardScore::tally($votes, \count($texts));
        $firstTally = AnswerCardScore::tally($first, \count($texts));
        $options = [];
        foreach ($texts as $rank => $text) {
            $options[] = [
                'letter' => AnswerCardDeck::LETTERS[$rank],
                'text' => $text,
                'count' => $tally[$rank],
                'percent' => self::percent($tally[$rank], \count($votes)),
                'firstPercent' => 1 === $session->getRound() ? self::percent($firstTally[$rank], \count($first)) : null,
                'right' => $rank === $question->getCorrectOption(),
                'names' => array_map(static fn (int $unit): string => $units[$unit]['label'], array_keys($votes, $rank, true)),
            ];
        }

        $called = null;
        $unit = $session->getCalledUnit();
        if (null !== $unit && isset($units[$unit], $votes[$unit])) {
            $speaker = $students[$session->getCalledStudentId() ?? 0] ?? null;
            $called = [
                'label' => $units[$unit]['label'],
                'speaker' => null === $speaker ? $units[$unit]['label'] : AnswerCardRoster::shortName($speaker),
                'letter' => AnswerCardDeck::LETTERS[$votes[$unit]],
            ];
        }

        return new AnswerCardView($session, $question, AnswerCardMode::Quiz === $session->getMode() ? \count($session->getQuestions()) : null, $units, $options, $called);
    }

    private static function percent(int $count, int $total): int
    {
        return 0 === $total ? 0 : (int) round(100 * $count / $total);
    }

    /** @param list<string> $names */
    private function label(?int $group, array $names): string
    {
        return null === $group ? ($names[0] ?? '-') : $this->translator->trans('answerCardGroupLabel', ['%number%' => $group]);
    }

    /**
     * @param array<int, User> $students
     * @param list<int>        $ids
     *
     * @return list<User>
     */
    private function pick(array $students, array $ids): array
    {
        return array_values(array_filter(array_map(static fn (int $id): ?User => $students[$id] ?? null, $ids)));
    }
}
