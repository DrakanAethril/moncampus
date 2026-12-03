<?php

declare(strict_types=1);

namespace App\Service\QuizLive;

use App\Entity\QuizLiveSession;

/**
 * A live contest's results as a CSV, for its host: one line per player in rank order, a column per
 * question with a right answer (1 right, 0 wrong or silent, empty for a question they joined too
 * late to see), their right answers out of the questions and that score brought to a mark out of
 * 20 - then each question's success rate and the mean mark, for the class (a contest of a class)
 * and for everybody.
 *
 * Votes are left out: they have no right answer. A question keeps its number in the contest, the
 * one the « Analyse par question » tab shows. The rates count like that tab - the players in the
 * room when the question closed -, the mean like the results' « Taux de bonnes réponses ».
 *
 * @phpstan-import-type ResultSheet from LiveResultSheet
 */
final class LiveResultCsv
{
    public function __construct(private readonly LiveResultSheet $sheets)
    {
    }

    /**
     * The whole file as a string - a contest is a few dozen players. Semicolons and a UTF-8 BOM,
     * like every export of this repository: it is opened in a French Excel.
     */
    public function export(QuizLiveSession $session): string
    {
        $stream = fopen('php://temp', 'r+');
        if (false === $stream) {
            throw new \RuntimeException('Cannot open a temporary stream.');
        }
        fwrite($stream, "\xEF\xBB\xBF");
        foreach (self::lines($this->sheets->of($session), $session->getProgram()?->getDisplayShortName()) as $line) {
            fputcsv($stream, $line, ';', '"', '');
        }
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    public function filename(QuizLiveSession $session): string
    {
        $name = (string) $session->getQuizInstance()?->getName();
        $slug = trim(strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name))), '-');
        $date = ($session->getFinishedAt() ?? $session->getCreatedAt())->format('Y-m-d');

        return implode('-', array_filter(['concours', '' === $slug ? null : $slug, $date])).'.csv';
    }

    /**
     * The file's lines, on the sheet alone. `$class` is the contest's class, null for a contest of
     * no class - which then has no class line.
     *
     * @param array{rows: list<array{rank: int, name: string, status: 'class'|'account'|'guest', marks: list<string>, seen: list<bool>, right: int}>, scored: int, graded: list<bool>} $sheet
     *
     * @return list<list<string>>
     */
    public static function lines(array $sheet, ?string $class): array
    {
        $graded = array_keys(array_filter($sheet['graded']));
        $scored = $sheet['scored'];

        $header = ['Rang', 'Participant', 'Statut'];
        foreach ($graded as $index) {
            $header[] = 'Q'.($index + 1);
        }
        $header[] = \sprintf('Bonnes réponses (sur %d)', $scored);
        $header[] = 'Note sur 20';
        $lines = [$header];

        foreach ($sheet['rows'] as $row) {
            $line = [(string) $row['rank'], self::text($row['name']), self::status($row['status'], null !== $class)];
            foreach ($graded as $index) {
                $line[] = match (true) {
                    'right' === ($row['marks'][$index] ?? null) => '1',
                    $row['seen'][$index] ?? false => '0',
                    default => '',
                };
            }
            $line[] = (string) $row['right'];
            $line[] = self::mark($row['right'], $scored);
            $lines[] = $line;
        }

        $lines[] = [];
        if (null !== $class) {
            $members = array_values(array_filter($sheet['rows'], static fn (array $row): bool => 'class' === $row['status']));
            $lines[] = self::summary('Taux de réussite - classe '.$class, $members, $graded, $scored);
        }
        $lines[] = self::summary('Taux de réussite - tous les participants', $sheet['rows'], $graded, $scored);

        return $lines;
    }

    /**
     * Each question's success rate among the players in the room when it closed, then the rate
     * over the whole contest and the mean mark out of 20 - empty where nobody counts.
     *
     * @param list<array{marks: list<string>, seen: list<bool>, right: int}> $rows
     * @param list<int>                                                      $graded
     *
     * @return list<string>
     */
    private static function summary(string $label, array $rows, array $graded, int $scored): array
    {
        $line = ['', $label, ''];
        foreach ($graded as $index) {
            $present = \count(array_filter($rows, static fn (array $row): bool => $row['seen'][$index] ?? false));
            $right = \count(array_filter($rows, static fn (array $row): bool => 'right' === ($row['marks'][$index] ?? null)));
            $rate = LiveQuestionAnalysis::rate($right, $present);
            $line[] = null === $rate ? '' : $rate.' %';
        }

        $right = array_sum(array_column($rows, 'right'));
        $rate = LiveQuestionAnalysis::rate($right, \count($rows) * $scored);
        $line[] = null === $rate ? '' : $rate.' %';
        $line[] = [] === $rows || 0 === $scored ? '' : self::decimal($right / \count($rows) / $scored * 20);

        return $line;
    }

    private static function mark(int $right, int $scored): string
    {
        return 0 === $scored ? '' : self::decimal($right / $scored * 20);
    }

    private static function decimal(float $value): string
    {
        return number_format($value, 2, ',', '');
    }

    private static function status(string $status, bool $classContest): string
    {
        return match ($status) {
            'class' => 'Classe',
            'guest' => 'Invité',
            default => $classContest ? 'Autre compte' : 'Compte',
        };
    }

    /**
     * A guest's nickname is free text: one opening on `=`, `+`, `-` or `@` would be read by the
     * spreadsheet as a formula.
     */
    private static function text(string $value): string
    {
        return '' !== $value && str_contains("=+-@\t\r", $value[0]) ? "'".$value : $value;
    }
}
