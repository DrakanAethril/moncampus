<?php

declare(strict_types=1);

namespace App\Tests\Service\OnlyOffice;

use App\Enum\OfficeFileType;
use App\Service\CsvTable;
use App\Service\OnlyOffice\BlankOfficeDocument;
use App\Service\OnlyOffice\CsvWorkbook;
use App\Service\UploadPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What a collaborative document may start from (design/validated/collaborative-office-documents.md
 * §9): the three blank files, the formats a model comes in, and what a CSV's cells become.
 */
final class OfficeModelFormatsTest extends TestCase
{
    /** The field and the reading are two lists; a format in one and not the other is a dead end. */
    public function testEveryModelTheFieldAcceptsMakesADocument(): void
    {
        foreach (UploadPolicy::officeModels()->extensions() as $extension) {
            self::assertNotNull(OfficeFileType::fromModelFilename('modele.'.$extension), $extension);
        }

        self::assertSame(OfficeFileType::Slide, OfficeFileType::fromModelFilename('Exposé.ODP'));
        self::assertNull(OfficeFileType::fromModelFilename('modele.pdf'));
        self::assertNull(OfficeFileType::fromModelFilename('modele.docm'));
    }

    /** Every part is well-formed XML, and every relationship leads to a part that exists. */
    #[DataProvider('types')]
    public function testABlankFileIsAConsistentPackage(OfficeFileType $type): void
    {
        $parts = $this->parts(BlankOfficeDocument::bytes($type));
        self::assertArrayHasKey('[Content_Types].xml', $parts);

        foreach ($parts as $name => $content) {
            $xml = new \DOMDocument();
            self::assertTrue($xml->loadXML($content), $name);

            if ('[Content_Types].xml' === $name) {
                foreach ($xml->getElementsByTagName('Override') as $override) {
                    self::assertArrayHasKey(ltrim($override->getAttribute('PartName'), '/'), $parts);
                }
            }

            if (str_ends_with($name, '.rels')) {
                $folder = \dirname($name, 2);
                foreach ($xml->getElementsByTagName('Relationship') as $relationship) {
                    $target = ('.' === $folder ? '' : $folder.'/').$relationship->getAttribute('Target');
                    $target = (string) preg_replace('#[^/]+/\.\./#', '', $target);
                    self::assertArrayHasKey($target, $parts, $name.' -> '.$target);
                }
            }
        }
    }

    /** @return iterable<string, array{OfficeFileType}> */
    public static function types(): iterable
    {
        foreach (OfficeFileType::cases() as $type) {
            yield $type->value => [$type];
        }
    }

    public function testACsvKeepsItsLeadingZerosAndReadsFrenchNumbersAndDates(): void
    {
        $csv = "Ville;CP;Montant;Date;Note\nBourg;01000;\"1\u{A0}234,56\";22/12/2026;=1+1\nLimoges;87000;-0,5;31/02/2026;a & <b>\n";
        $cells = $this->cells(CsvWorkbook::bytes(CsvTable::fromContent($csv)));

        self::assertSame(['text', 'Ville'], $cells['A1']);
        self::assertSame(['text', '01000'], $cells['B2']);
        self::assertSame(['number', '87000'], $cells['B3']);
        self::assertSame(['number', '1234.56'], $cells['C2']);
        self::assertSame(['number', '-0.5'], $cells['C3']);
        self::assertSame(['date', '46378'], $cells['D2']);
        self::assertSame(['text', '31/02/2026'], $cells['D3'], 'A day that does not exist stays as it was typed.');
        self::assertSame(['text', '=1+1'], $cells['E2'], 'A CSV carries values, never formulas.');
        self::assertSame(['text', 'a & <b>'], $cells['E3']);
    }

    public function testACsvReadsWindowsAccentsLongNumbersAndColumnsPastZ(): void
    {
        $row = array_fill(0, 28, 'x');
        $row[0] = mb_convert_encoding('Élève', 'Windows-1252', 'UTF-8');
        $row[1] = '1234567890123456';
        $row[27] = "tab\x0Bvertical";
        $cells = $this->cells(CsvWorkbook::bytes(CsvTable::fromContent(implode(',', $row))));

        self::assertSame(['text', 'Élève'], $cells['A1']);
        self::assertSame(['text', '1234567890123456'], $cells['B1']);
        self::assertSame(['text', 'tabvertical'], $cells['AB1']);
    }

    /** A date or a number too wide for its column shows as « ##### ». */
    public function testACsvsColumnsAreAsWideAsWhatTheyHold(): void
    {
        $sheet = $this->parts(CsvWorkbook::bytes(CsvTable::fromContent("Date;Remarque\n22/12/2026;".str_repeat('x', 200)."\n")))['xl/worksheets/sheet1.xml'];

        self::assertStringContainsString('<cols><col min="1" max="1" width="12" customWidth="1"/><col min="2" max="2" width="50" customWidth="1"/></cols><sheetData>', $sheet);
    }

    public function testAnEmptyCsvIsAnEmptySheet(): void
    {
        self::assertSame([], $this->cells(CsvWorkbook::bytes(CsvTable::fromContent(''))));
    }

    /** @return array<string, array{string, string}> reference => [kind, value] */
    private function cells(string $workbook): array
    {
        $xml = new \DOMDocument();
        self::assertTrue($xml->loadXML($this->parts($workbook)['xl/worksheets/sheet1.xml']));

        $cells = [];
        foreach ($xml->getElementsByTagName('c') as $cell) {
            $kind = 'inlineStr' === $cell->getAttribute('t') ? 'text' : ('1' === $cell->getAttribute('s') ? 'date' : 'number');
            $cells[$cell->getAttribute('r')] = [$kind, $cell->textContent];
        }

        return $cells;
    }

    /** @return array<string, string> */
    private function parts(string $bytes): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'office-test-');
        file_put_contents($path, $bytes);
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path));

        $parts = [];
        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $parts[(string) $zip->getNameIndex($index)] = (string) $zip->getFromIndex($index);
        }
        $zip->close();
        unlink($path);

        return $parts;
    }
}
