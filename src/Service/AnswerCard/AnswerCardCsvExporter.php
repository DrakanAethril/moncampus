<?php

declare(strict_types=1);

namespace App\Service\AnswerCard;

use App\Entity\AnswerCardQuestion;
use App\Entity\AnswerCardSession;
use App\Entity\Grade;
use App\Enum\AnswerCardCountedVote;
use App\Enum\GradeStatus;
use App\Repository\GradeRepository;
use App\Service\ClassRoster;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * A session as a CSV: one line per student, a column per vote, the marks only when it is graded -
 * the gradebook's own once they are written there. Semicolons and a UTF-8 BOM, like every export of
 * this repository: it is opened in Excel, in French.
 */
final readonly class AnswerCardCsvExporter
{
    public function __construct(
        private AnswerCardRoster $roster,
        private ClassRoster $names,
        private GradeRepository $grades,
    ) {
    }

    public function export(AnswerCardSession $session): string
    {
        $questions = $session->getQuestions();
        $twice = AnswerCardScore::votedTwice($questions);
        $evaluation = AnswerCardGradeConverter::activeEvaluation($session);
        $written = [];
        foreach (null === $evaluation ? [] : $this->grades->findForEvaluation($evaluation) as $grade) {
            $written[(int) $grade->getStudent()?->getId()] = $grade;
        }

        $header = ['Nom', 'Prénom', ...($session->isByGroup() ? ['Groupe'] : [])];
        $right = ['Bonne réponse', '', ...($session->isByGroup() ? [''] : [])];
        $rates = ['Réussite (%)', '', ...($session->isByGroup() ? [''] : [])];
        foreach ($questions as $index => $question) {
            foreach ($this->rounds($question) as $round) {
                $header[] = 'Q'.($index + 1).(null === $question->getSecondVotes() ? '' : (0 === $round ? ' 1er vote' : ' 2e vote'));
                $right[] = $this->letter($question->getCorrectOption());
                $rates[] = (string) (AnswerCardScore::rate($question, $round) ?? '');
            }
        }
        $header[] = 'Bonnes réponses'.($twice ? (AnswerCardCountedVote::Last === $session->getCountedVote() ? ' (dernier vote)' : ' (1er vote)') : '');
        $header[] = 'Questions comptées';
        if ($session->isGraded()) {
            $header[] = 'Note sur '.$this->number($session->getScale());
        }

        $lines = [$header];
        foreach ($this->roster->byName($session) as ['student' => $student, 'unit' => $unit]) {
            $line = [$this->names->surname($student), $this->names->given($student), ...($session->isByGroup() ? [(string) $session->getUnits()[$unit]['group']] : [])];
            foreach ($questions as $question) {
                foreach ($this->rounds($question) as $round) {
                    $line[] = $this->letter($question->votesOf($round)[$unit] ?? null);
                }
            }
            $score = AnswerCardScore::of($questions, $unit, $session->getCountedVote(), $session->getMissedCard());
            $line[] = (string) $score['right'];
            $line[] = (string) $score['counted'];
            if ($session->isGraded()) {
                $line[] = null !== $evaluation
                    ? $this->grade($written[(int) $student->getId()] ?? null)
                    : ($score['read'] > 0 && $score['counted'] > 0 ? $this->number($session->getScale() * $score['right'] / $score['counted']) : '');
            }
            $lines[] = $line;
        }
        $lines[] = $right;
        $lines[] = $rates;

        return "\u{FEFF}".implode('', array_map(fn (array $line): string => implode(';', array_map($this->escape(...), $line))."\r\n", $lines));
    }

    public static function filename(AnswerCardSession $session): string
    {
        $slug = (new AsciiSlugger())->slug('' !== $session->getTitle() ? $session->getTitle() : 'questions-eclair')->lower()->truncate(80)->trimEnd('-')->toString();

        return 'cartes-'.('' !== $slug ? $slug.'-' : '').$session->getStartedAt()->format('Y-m-d').'.csv';
    }

    /** @return list<int> */
    private function rounds(AnswerCardQuestion $question): array
    {
        return null === $question->getSecondVotes() ? [0] : [0, 1];
    }

    private function letter(?int $option): string
    {
        return null === $option ? '' : AnswerCardDeck::LETTERS[$option];
    }

    private function grade(?Grade $grade): string
    {
        return match ($grade?->getStatus()) {
            GradeStatus::Normal => null === $grade->getValue() ? '' : $this->number($grade->getValue()),
            GradeStatus::Absent => 'Absent',
            GradeStatus::NotEvaluated => 'Non évalué',
            default => '',
        };
    }

    /** « 12,5 »: a comma, or Excel reads a date. */
    private function number(float $value): string
    {
        return str_replace('.', ',', (string) round($value, 2));
    }

    private function escape(string $value): string
    {
        $line = str_replace(["\r\n", "\n", "\r"], ' ', $value);

        return '"'.str_replace('"', '""', 1 === preg_match('/^[=+\-@\t]/', $line) ? "'".$line : $line).'"';
    }
}
