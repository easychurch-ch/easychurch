<?php

namespace App\Support\Lists;

/**
 * Minimaler XLSX-Schreiber ohne Zusatzpaket (ZIP im Modus «stored»): ein Blatt, fette Kopfzeile, Zahlen und Daten als echte Werte.
 * Zellen: null, int/float, ['date' => 'Y-m-d'], sonst Text.
 */
final class Xlsx
{
    /** @param list<string> $header @param list<list<mixed>> $rows */
    public static function build(string $sheet, array $header, array $rows): string
    {
        $col = fn (int $i) => ($i >= 26 ? chr(64 + intdiv($i, 26)) : '').chr(65 + $i % 26);
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>';
        $all = [$header, ...$rows];
        foreach ($all as $r => $cells) {
            $x .= '<row r="'.($r + 1).'">';
            foreach (array_values($cells) as $c => $v) {
                $ref = $col($c).($r + 1);
                if ($v === null || $v === '') {
                    continue;
                }
                if ($r === 0) {
                    $x .= "<c r=\"$ref\" s=\"1\" t=\"inlineStr\"><is><t>".self::esc((string) $v).'</t></is></c>';
                } elseif (is_array($v) && isset($v['date'])) {
                    $ts = strtotime($v['date'].' 00:00:00 UTC');
                    $x .= $ts === false ? '' : "<c r=\"$ref\" s=\"2\"><v>".(intdiv($ts, 86400) + 25569).'</v></c>';
                } elseif (is_int($v) || is_float($v)) {
                    $x .= "<c r=\"$ref\"><v>$v</v></c>";
                } else {
                    $x .= "<c r=\"$ref\" t=\"inlineStr\"><is><t xml:space=\"preserve\">".self::esc((string) $v).'</t></is></c>';
                }
            }
            $x .= '</row>';
        }
        $x .= '</sheetData></worksheet>';

        $name = self::esc(mb_substr(str_replace(["\\", "/", "?", "*", "[", "]", ":"], " ", $sheet), 0, 31) ?: "Export");

        return self::zip([
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.$name.'" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="dd.mm.yyyy"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml' => $x,
        ]);
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** @param array<string, string> $files */
    private static function zip(array $files): string
    {
        $out = '';
        $central = '';
        $n = 0;
        foreach ($files as $name => $data) {
            $crc = crc32($data);
            $len = strlen($data);
            $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, 0, 0x21, $crc, $len, $len, strlen($name), 0).$name;
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, 0, 0x21, $crc, $len, $len, strlen($name), 0, 0, 0, 0, 0, strlen($out)).$name;
            $out .= $local.$data;
            $n++;
        }

        return $out.$central.pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, strlen($central), strlen($out), 0);
    }
}
