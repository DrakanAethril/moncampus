<?php

declare(strict_types=1);

namespace App\Service\OnlyOffice;

use App\Enum\OfficeFileType;

/**
 * An empty .docx, .xlsx or .pptx, written here rather than shipped: the smallest Office Open XML
 * package Word, Excel, PowerPoint and OnlyOffice open (one paragraph, one sheet, one title slide -
 * BlankPresentation), in French, with nothing borrowed from anybody's template.
 */
final class BlankOfficeDocument
{
    public static function bytes(OfficeFileType $type): string
    {
        return self::package(match ($type) {
            OfficeFileType::Word => self::documentParts(),
            OfficeFileType::Cell => self::workbookParts('<sheetData/>'),
            OfficeFileType::Slide => BlankPresentation::parts(),
        });
    }

    /**
     * A one-sheet workbook around a content of the caller's (CsvWorkbook): `<sheetData>`, `<cols>`
     * before it if any. Style 1 is a date.
     */
    public static function workbook(string $sheet): string
    {
        return self::package(self::workbookParts($sheet));
    }

    /** @param array<string, string> $parts name => content */
    private static function package(array $parts): string
    {
        $path = tempnam(sys_get_temp_dir(), 'blank-office-');
        if (false === $path) {
            throw new \RuntimeException('Could not create a temporary file.');
        }

        $zip = new \ZipArchive();
        if (true !== $zip->open($path, \ZipArchive::OVERWRITE)) {
            throw new \RuntimeException('Could not write a blank office document.');
        }

        foreach ($parts as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    /** @return array<string, string> */
    private static function documentParts(): array
    {
        $declaration = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";

        return [
            '[Content_Types].xml' => $declaration.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
                .'<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
                .'</Types>',
            '_rels/.rels' => $declaration.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
                .'</Relationships>',
            'word/_rels/document.xml.rels' => $declaration.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                .'</Relationships>',
            'word/styles.xml' => $declaration.'<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
                .'<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Carlito" w:hAnsi="Carlito" w:cs="Carlito"/><w:sz w:val="22"/><w:lang w:val="fr-FR"/></w:rPr></w:rPrDefault>'
                .'<w:pPrDefault><w:pPr><w:spacing w:after="160" w:line="259" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
                .'</w:styles>',
            'word/document.xml' => $declaration.'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
                .'<w:body><w:p/><w:sectPr><w:pgSz w:w="11906" w:h="16838"/>'
                .'<w:pgMar w:top="1417" w:right="1417" w:bottom="1417" w:left="1417" w:header="708" w:footer="708" w:gutter="0"/></w:sectPr></w:body>'
                .'</w:document>',
        ];
    }

    /** @return array<string, string> */
    private static function workbookParts(string $sheet): array
    {
        $declaration = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";

        return [
            '[Content_Types].xml' => $declaration.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                .'</Types>',
            '_rels/.rels' => $declaration.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                .'</Relationships>',
            'xl/_rels/workbook.xml.rels' => $declaration.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                .'</Relationships>',
            'xl/workbook.xml' => $declaration.'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<sheets><sheet name="Feuil1" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/worksheets/sheet1.xml' => $declaration.'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.$sheet.'</worksheet>',
            // Format 14 is the short date of whoever reads the file: 22/12/2026 in French.
            'xl/styles.xml' => $declaration.'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<fonts count="1"><font><sz val="11"/><name val="Carlito"/><family val="2"/></font></fonts>'
                .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                .'<xf numFmtId="14" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
                .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
                .'</styleSheet>',
        ];
    }
}
