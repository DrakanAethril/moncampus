<?php

declare(strict_types=1);

namespace App\Service\OnlyOffice;

use App\Service\CsvTable;

/**
 * A CSV as a one-sheet .xlsx: the model of a collaborative spreadsheet.
 *
 * Written here rather than left to OnlyOffice's converter, for what a French class puts in a CSV:
 *
 * - « 12,5 » is a number, and so is « 1 234,56 » as Excel exports it (non-breaking spaces);
 * - « 01000 » and « 0612345678 » are **not**: a leading zero is a postcode or a phone number, and
 *   reading it as a number would lose it. The same goes for more than fifteen digits, past which a
 *   spreadsheet rounds;
 * - « 22/12/2026 » and « 2026-12-22 » are dates;
 * - everything else is text, a cell starting with « = » included: a CSV carries values, never
 *   formulas.
 */
final class CsvWorkbook
{
    /** The first day whose serial number every spreadsheet agrees on (Excel believes in 29/02/1900). */
    private const string FIRST_DATE = '1900-03-01';

    /** The most characters a cell holds, in Excel as in OnlyOffice. */
    private const int CELL_MAX_LENGTH = 32767;

    private const int STYLE_DATE = 1;

    // Column widths, in characters: a number or a date that does not fit shows as « ##### ».
    private const int MIN_WIDTH = 10;
    private const int MAX_WIDTH = 50;

    public static function bytes(CsvTable $table): string
    {
        return BlankOfficeDocument::workbook(self::columns($table->rows()).self::sheetData($table->rows()));
    }

    /**
     * Each column as wide as what it holds, within reason.
     *
     * @param list<list<string>> $rows
     */
    private static function columns(array $rows): string
    {
        $widths = [];
        foreach ($rows as $row) {
            foreach ($row as $column => $value) {
                $widths[$column] = max($widths[$column] ?? self::MIN_WIDTH, min(self::MAX_WIDTH, mb_strlen($value) + 2));
            }
        }

        $xml = '';
        foreach ($widths as $column => $width) {
            $xml .= \sprintf('<col min="%1$d" max="%1$d" width="%2$d" customWidth="1"/>', $column + 1, $width);
        }

        return '' === $xml ? '' : '<cols>'.$xml.'</cols>';
    }

    /** @param list<list<string>> $rows */
    private static function sheetData(array $rows): string
    {
        $xml = '<sheetData>';
        foreach ($rows as $index => $row) {
            $cells = '';
            foreach ($row as $column => $value) {
                $cells .= self::cell(self::columnName($column).($index + 1), $value);
            }
            if ('' !== $cells) {
                $xml .= '<row r="'.($index + 1).'">'.$cells.'</row>';
            }
        }

        return $xml.'</sheetData>';
    }

    private static function cell(string $reference, string $value): string
    {
        if ('' === trim($value)) {
            return '';
        }

        $number = self::number($value);
        if (null !== $number) {
            return '<c r="'.$reference.'"><v>'.$number.'</v></c>';
        }

        $date = self::dateSerial($value);
        if (null !== $date) {
            return '<c r="'.$reference.'" s="'.self::STYLE_DATE.'"><v>'.$date.'</v></c>';
        }

        // A character XML 1.0 forbids would make the whole workbook unreadable.
        $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '';

        return '<c r="'.$reference.'" t="inlineStr"><is><t xml:space="preserve">'
            .htmlspecialchars(mb_substr($text, 0, self::CELL_MAX_LENGTH), \ENT_XML1 | \ENT_QUOTES, 'UTF-8').'</t></is></c>';
    }

    /** The number as a workbook writes it, or null when the cell is not one. */
    private static function number(string $value): ?string
    {
        $value = trim($value);
        if (1 === preg_match('/^-?\d{1,3}(?:[\x{A0}\x{202F}]\d{3})+(?:[.,]\d+)?$/u', $value)) {
            $value = (string) preg_replace('/[\x{A0}\x{202F}]/u', '', $value);
        }

        if (1 !== preg_match('/^-?(?:0|[1-9]\d*)(?:[.,]\d+)?$/', $value) || \strlen((string) preg_replace('/\D/', '', $value)) > 15) {
            return null;
        }

        return str_replace(',', '.', $value);
    }

    private static function dateSerial(string $value): ?int
    {
        $value = trim($value);
        if (1 === preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $parts)) {
            [, $day, $month, $year] = $parts;
        } elseif (1 === preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) {
            [, $year, $month, $day] = $parts;
        } else {
            return null;
        }

        if (!checkdate((int) $month, (int) $day, (int) $year)) {
            return null;
        }

        $utc = new \DateTimeZone('UTC');
        $date = new \DateTimeImmutable(\sprintf('%04d-%02d-%02d', $year, $month, $day), $utc);
        if ($date < new \DateTimeImmutable(self::FIRST_DATE, $utc)) {
            return null;
        }

        return (int) new \DateTimeImmutable('1899-12-30', $utc)->diff($date)->days;
    }

    /** 0 => A, 25 => Z, 26 => AA. */
    private static function columnName(int $column): string
    {
        $name = '';
        for ($rest = $column + 1; $rest > 0; $rest = intdiv($rest - 1, 26)) {
            $name = \chr(65 + ($rest - 1) % 26).$name;
        }

        return $name;
    }
}
