<?php

declare(strict_types=1);

namespace App\Service\OnlyOffice;

/**
 * The parts of an empty .pptx (BlankOfficeDocument writes the package): one 16:9 title slide.
 *
 * Bigger than an empty document or workbook because a presentation cannot do without a theme and a
 * slide master, and because « Nouvelle diapositive » offers the layouts the file carries, and no
 * other: the five a class uses are here.
 */
final class BlankPresentation
{
    private const string DECLARATION = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";
    private const string NAMESPACES = 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
        .' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
        .' xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';
    private const string RELATIONSHIP = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
    private const string CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.';

    // English Metric Units, 914 400 to the inch: 13.333 x 7.5 inches is 16:9.
    private const int WIDTH = 12192000;
    private const int HEIGHT = 6858000;

    private const array TITLE_BOX = [838200, 365125, 10515600, 1325563];
    private const array BODY_BOX = [838200, 1825625, 10515600, 4351338];

    /** @return array<string, string> */
    public static function parts(): array
    {
        $layouts = self::layouts();
        $layoutTypes = $layoutIds = $masterRelationships = '';
        $parts = [];

        foreach ($layouts as $index => $layout) {
            $number = $index + 1;
            $layoutTypes .= self::override('/ppt/slideLayouts/slideLayout'.$number.'.xml', 'presentationml.slideLayout+xml');
            $layoutIds .= '<p:sldLayoutId id="'.(2147483649 + $index).'" r:id="rId'.$number.'"/>';
            $masterRelationships .= self::relationship($number, 'slideLayout', '../slideLayouts/slideLayout'.$number.'.xml');
            $parts['ppt/slideLayouts/slideLayout'.$number.'.xml'] = self::DECLARATION
                .'<p:sldLayout '.self::NAMESPACES.' type="'.$layout['type'].'" preserve="1">'
                .'<p:cSld name="'.$layout['name'].'">'.self::tree($layout['shapes'].self::footers()).'</p:cSld>'
                .'<p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sldLayout>';
            $parts['ppt/slideLayouts/_rels/slideLayout'.$number.'.xml.rels'] = self::relationships(self::relationship(1, 'slideMaster', '../slideMasters/slideMaster1.xml'));
        }

        return [
            '[Content_Types].xml' => self::DECLARATION.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .self::override('/ppt/presentation.xml', 'presentationml.presentation.main+xml')
                .self::override('/ppt/slideMasters/slideMaster1.xml', 'presentationml.slideMaster+xml')
                .$layoutTypes
                .self::override('/ppt/slides/slide1.xml', 'presentationml.slide+xml')
                .self::override('/ppt/theme/theme1.xml', 'theme+xml')
                .'</Types>',
            '_rels/.rels' => self::relationships(self::relationship(1, 'officeDocument', 'ppt/presentation.xml')),
            'ppt/_rels/presentation.xml.rels' => self::relationships(
                self::relationship(1, 'slideMaster', 'slideMasters/slideMaster1.xml')
                .self::relationship(2, 'slide', 'slides/slide1.xml')
                .self::relationship(3, 'theme', 'theme/theme1.xml')
            ),
            'ppt/presentation.xml' => self::DECLARATION.'<p:presentation '.self::NAMESPACES.' saveSubsetFonts="1">'
                .'<p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rId1"/></p:sldMasterIdLst>'
                .'<p:sldIdLst><p:sldId id="256" r:id="rId2"/></p:sldIdLst>'
                .'<p:sldSz cx="'.self::WIDTH.'" cy="'.self::HEIGHT.'"/><p:notesSz cx="6858000" cy="9144000"/>'
                .'</p:presentation>',
            'ppt/slideMasters/slideMaster1.xml' => self::DECLARATION.'<p:sldMaster '.self::NAMESPACES.'>'
                .'<p:cSld><p:bg><p:bgRef idx="1001"><a:schemeClr val="bg1"/></p:bgRef></p:bg>'
                .self::tree(
                    self::placeholder(2, 'Titre', 'type="title"', self::TITLE_BOX, 'Modifiez le titre', 'anchor="ctr"')
                    .self::placeholder(3, 'Texte', 'type="body" idx="1"', self::BODY_BOX, 'Modifiez le texte')
                    .self::footers(true)
                ).'</p:cSld>'
                .'<p:clrMap bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2" accent1="accent1" accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6" hlink="hlink" folHlink="folHlink"/>'
                .'<p:sldLayoutIdLst>'.$layoutIds.'</p:sldLayoutIdLst>'
                .self::textStyles().'</p:sldMaster>',
            'ppt/slideMasters/_rels/slideMaster1.xml.rels' => self::relationships($masterRelationships.self::relationship(\count($layouts) + 1, 'theme', '../theme/theme1.xml')),
            'ppt/slides/slide1.xml' => self::DECLARATION.'<p:sld '.self::NAMESPACES.'><p:cSld>'
                .self::tree(
                    self::placeholder(2, 'Titre', 'type="ctrTitle"')
                    .self::placeholder(3, 'Sous-titre', 'type="subTitle" idx="1"')
                ).'</p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>',
            'ppt/slides/_rels/slide1.xml.rels' => self::relationships(self::relationship(1, 'slideLayout', '../slideLayouts/slideLayout1.xml')),
            'ppt/theme/theme1.xml' => self::theme(),
        ] + $parts;
    }

    /** @return list<array{type: string, name: string, shapes: string}> */
    private static function layouts(): array
    {
        $title = self::placeholder(2, 'Titre', 'type="title"', null, 'Modifiez le titre');

        return [
            ['type' => 'title', 'name' => 'Diapositive de titre', 'shapes' => self::placeholder(2, 'Titre', 'type="ctrTitle"', [1524000, 1122363, 9144000, 2387600], 'Modifiez le titre', 'anchor="b"', '<a:lvl1pPr algn="ctr"><a:defRPr sz="6000"/></a:lvl1pPr>')
                .self::placeholder(3, 'Sous-titre', 'type="subTitle" idx="1"', [1524000, 3602038, 9144000, 1655762], 'Modifiez le sous-titre', '', '<a:lvl1pPr marL="0" indent="0" algn="ctr"><a:buNone/><a:defRPr sz="2400"/></a:lvl1pPr>')],
            ['type' => 'obj', 'name' => 'Titre et contenu', 'shapes' => $title.self::placeholder(3, 'Contenu', 'idx="1"', null, 'Modifiez le texte')],
            ['type' => 'twoObj', 'name' => 'Deux contenus', 'shapes' => $title
                .self::placeholder(3, 'Contenu 1', 'sz="half" idx="1"', [838200, 1825625, 5181600, 4351338], 'Modifiez le texte')
                .self::placeholder(4, 'Contenu 2', 'sz="half" idx="2"', [6172200, 1825625, 5181600, 4351338], 'Modifiez le texte')],
            ['type' => 'titleOnly', 'name' => 'Titre seul', 'shapes' => $title],
            ['type' => 'blank', 'name' => 'Vide', 'shapes' => ''],
        ];
    }

    /**
     * Date, footer and slide number: placed by the master, repeated by every layout so that they can
     * be inserted on any slide.
     */
    private static function footers(bool $placed = false): string
    {
        $style = static fn (string $align): string => $placed ? '<a:lvl1pPr algn="'.$align.'"><a:defRPr sz="1200"><a:solidFill><a:schemeClr val="tx1"><a:tint val="75000"/></a:schemeClr></a:solidFill></a:defRPr></a:lvl1pPr>' : '';

        return self::placeholder(10, 'Date', 'type="dt" sz="half" idx="10"', $placed ? [838200, 6356350, 2743200, 365125] : null, '', $placed ? 'anchor="ctr"' : '', $style('l'))
            .self::placeholder(11, 'Pied de page', 'type="ftr" sz="quarter" idx="11"', $placed ? [4038600, 6356350, 4114800, 365125] : null, '', $placed ? 'anchor="ctr"' : '', $style('ctr'))
            .self::placeholder(12, 'Numéro de diapositive', 'type="sldNum" sz="quarter" idx="12"', $placed ? [8610600, 6356350, 2743200, 365125] : null, '#', $placed ? 'anchor="ctr"' : '', $style('r'));
    }

    /** @param array{int, int, int, int}|null $box x, y, width, height - null inherits the layout's or the master's */
    private static function placeholder(int $id, string $name, string $attributes, ?array $box = null, string $text = '', string $body = '', string $style = ''): string
    {
        $paragraph = match ($text) {
            '' => '<a:p><a:endParaRPr lang="fr-FR"/></a:p>',
            '#' => '<a:p><a:fld id="{B6F15528-21DE-4FAA-801E-634DDDAF4B2B}" type="slidenum"><a:rPr lang="fr-FR"/><a:t>‹N°›</a:t></a:fld><a:endParaRPr lang="fr-FR"/></a:p>',
            default => '<a:p><a:r><a:rPr lang="fr-FR"/><a:t>'.$text.'</a:t></a:r><a:endParaRPr lang="fr-FR"/></a:p>',
        };

        return '<p:sp><p:nvSpPr><p:cNvPr id="'.$id.'" name="'.$name.'"/><p:cNvSpPr><a:spLocks noGrp="1"/></p:cNvSpPr><p:nvPr><p:ph '.$attributes.'/></p:nvPr></p:nvSpPr>'
            .'<p:spPr>'.(null === $box ? '' : \sprintf('<a:xfrm><a:off x="%d" y="%d"/><a:ext cx="%d" cy="%d"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom>', ...$box)).'</p:spPr>'
            .'<p:txBody><a:bodyPr'.('' === $body ? '' : ' '.$body).'><a:normAutofit/></a:bodyPr><a:lstStyle>'.$style.'</a:lstStyle>'.$paragraph.'</p:txBody></p:sp>';
    }

    private static function tree(string $shapes): string
    {
        return '<p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            .'<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            .$shapes.'</p:spTree>';
    }

    private static function textStyles(): string
    {
        $run = static fn (int $size, string $font): string => '<a:defRPr sz="'.$size.'" kern="1200"><a:solidFill><a:schemeClr val="tx1"/></a:solidFill>'
            .'<a:latin typeface="+'.$font.'-lt"/><a:ea typeface="+'.$font.'-ea"/><a:cs typeface="+'.$font.'-cs"/></a:defRPr>';

        $body = $other = '';
        foreach ([2800, 2400, 2000, 1800, 1800] as $level => $size) {
            $body .= '<a:lvl'.($level + 1).'pPr marL="'.(228600 + 457200 * $level).'" indent="-228600" algn="l" defTabSz="914400" rtl="0" eaLnBrk="1" latinLnBrk="0" hangingPunct="1">'
                .'<a:lnSpc><a:spcPct val="90000"/></a:lnSpc><a:spcBef><a:spcPts val="'.(0 === $level ? 1000 : 500).'"/></a:spcBef>'
                .'<a:buFont typeface="Arial"/><a:buChar char="•"/>'.$run($size, 'mn').'</a:lvl'.($level + 1).'pPr>';
            $other .= '<a:lvl'.($level + 1).'pPr marL="'.(457200 * $level).'" algn="l" defTabSz="914400" rtl="0" eaLnBrk="1" latinLnBrk="0" hangingPunct="1">'.$run(1800, 'mn').'</a:lvl'.($level + 1).'pPr>';
        }

        return '<p:txStyles><p:titleStyle><a:lvl1pPr algn="l" defTabSz="914400" rtl="0" eaLnBrk="1" latinLnBrk="0" hangingPunct="1">'
            .'<a:lnSpc><a:spcPct val="90000"/></a:lnSpc><a:spcBef><a:spcPct val="0"/></a:spcBef><a:buNone/>'.$run(4400, 'mj').'</a:lvl1pPr></p:titleStyle>'
            .'<p:bodyStyle>'.$body.'</p:bodyStyle><p:otherStyle>'.$other.'</p:otherStyle></p:txStyles>';
    }

    private static function theme(): string
    {
        $colors = '';
        foreach (['dk1' => '1F1F1F', 'lt1' => 'FFFFFF', 'dk2' => '33415C', 'lt2' => 'E9ECF1', 'accent1' => '2F6690', 'accent2' => 'C8553D', 'accent3' => '5B8E7D', 'accent4' => 'E0A030', 'accent5' => '7A5C99', 'accent6' => '6B7A8F', 'hlink' => '1F5FAF', 'folHlink' => '7A4B8C'] as $name => $color) {
            $colors .= '<a:'.$name.'><a:srgbClr val="'.$color.'"/></a:'.$name.'>';
        }
        $font = '<a:latin typeface="Carlito"/><a:ea typeface=""/><a:cs typeface=""/>';
        $fill = '<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>';
        $line = static fn (int $width): string => '<a:ln w="'.$width.'" cap="flat" cmpd="sng" algn="ctr">'.$fill.'<a:prstDash val="solid"/></a:ln>';
        $effect = '<a:effectStyle><a:effectLst/></a:effectStyle>';

        return self::DECLARATION.'<a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="Formatool"><a:themeElements>'
            .'<a:clrScheme name="Formatool">'.$colors.'</a:clrScheme>'
            .'<a:fontScheme name="Formatool"><a:majorFont>'.$font.'</a:majorFont><a:minorFont>'.$font.'</a:minorFont></a:fontScheme>'
            .'<a:fmtScheme name="Formatool"><a:fillStyleLst>'.str_repeat($fill, 3).'</a:fillStyleLst>'
            .'<a:lnStyleLst>'.$line(6350).$line(12700).$line(19050).'</a:lnStyleLst>'
            .'<a:effectStyleLst>'.str_repeat($effect, 3).'</a:effectStyleLst>'
            .'<a:bgFillStyleLst>'.str_repeat($fill, 3).'</a:bgFillStyleLst></a:fmtScheme>'
            .'</a:themeElements></a:theme>';
    }

    private static function override(string $part, string $type): string
    {
        return '<Override PartName="'.$part.'" ContentType="'.self::CONTENT_TYPE.$type.'"/>';
    }

    private static function relationship(int $id, string $type, string $target): string
    {
        return '<Relationship Id="rId'.$id.'" Type="'.self::RELATIONSHIP.$type.'" Target="'.$target.'"/>';
    }

    private static function relationships(string $relationships): string
    {
        return self::DECLARATION.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$relationships.'</Relationships>';
    }
}
