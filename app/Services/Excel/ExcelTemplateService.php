<?php

namespace App\Services\Excel;

use ZipArchive;

class ExcelTemplateService
{
    /**
     * Generate official Bitanic Excel template for Student import.
     *
     * @return string Path to the generated temporary .xlsx file
     */
    public function generateStudentTemplate(): string
    {
        $headers = ['Nama Lengkap', 'Email', 'NIS/NISN', 'Nomor Telepon'];
        $columnWidths = [30, 36, 22, 22];
        $samples = [];

        return $this->buildXlsx('Data Siswa', $headers, $samples, $columnWidths);
    }

    /**
     * Generate official Bitanic Excel template for Teacher import.
     *
     * @return string Path to the generated temporary .xlsx file
     */
    public function generateTeacherTemplate(): string
    {
        $headers = ['Nama Lengkap', 'Email', 'NIP/NUPTK', 'Nomor Telepon'];
        $columnWidths = [32, 36, 26, 22];
        $samples = [];

        return $this->buildXlsx('Data Guru', $headers, $samples, $columnWidths);
    }

    /**
     * Generate a neat .xlsx file containing one-time initial credentials sorted by classroom and name.
     *
     * @param  array<int, array{classroom?: string|null, name: string, email: string, identifier_number?: string|null, role?: string|null, initial_password: string}>  $credentials
     * @return string Path to the generated temporary .xlsx file
     */
    public function generateInitialCredentialsExport(array $credentials): string
    {
        usort($credentials, static function (array $a, array $b): int {
            $classCmp = strcasecmp((string) ($a['classroom'] ?? ''), (string) ($b['classroom'] ?? ''));
            if ($classCmp !== 0) {
                return $classCmp;
            }

            return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        });

        $headers = [
            'No',
            'Kelas',
            'Nama Lengkap',
            'Email Login',
            'NIS / Identitas',
            'Peran',
            'Password Awal (Sekali Pakai)',
        ];
        $columnWidths = [6, 18, 28, 32, 18, 12, 26];

        $sanitize = static function (?string $val): string {
            $str = trim((string) ($val ?? ''));
            if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                return "'".$str;
            }

            return $str !== '' ? $str : '—';
        };

        $rows = [];
        foreach ($credentials as $idx => $cred) {
            $rows[] = [
                (string) ($idx + 1),
                $sanitize($cred['classroom'] ?? null),
                $sanitize($cred['name']),
                $sanitize($cred['email']),
                $sanitize($cred['identifier_number'] ?? null),
                $sanitize(ucfirst((string) ($cred['role'] ?? 'siswa'))),
                (string) $cred['initial_password'],
            ];
        }

        $rows[] = [
            '',
            'CATATAN',
            'Password di atas hanya ditampilkan satu kali dan wajib segera diganti saat login pertama.',
            '',
            '',
            '',
            '',
        ];

        return $this->buildXlsx('Kredensial Awal', $headers, $rows, $columnWidths);
    }

    /**
     * Construct OpenXML Spreadsheet package (.xlsx) using PHP ZipArchive.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string>>  $rows
     * @param  array<int, int>  $columnWidths
     */
    private function buildXlsx(string $sheetName, array $headers, array $rows, array $columnWidths): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'bitanic_tpl_').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        // 1. [Content_Types].xml
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
  <Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>
</Types>');

        // 2. _rels/.rels
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>');

        // 3. xl/workbook.xml
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets>
    <sheet name="'.htmlspecialchars($sheetName, ENT_XML1, 'UTF-8').'" sheetId="1" r:id="rId1"/>
  </sheets>
</workbook>');

        // 4. xl/_rels/workbook.xml.rels
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
  <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>
</Relationships>');

        // 5. xl/styles.xml (Bitanic Green Header #0C3C26, bold white font, neat thin borders)
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="2">
    <font><sz val="10"/><name val="Calibri"/><color rgb="FF1E293B"/></font>
    <font><b/><sz val="11"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>
  </fonts>
  <fills count="3">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF0C3C26"/></patternFill></fill>
  </fills>
  <borders count="2">
    <border><left/><right/><top/><bottom/></border>
    <border>
      <left style="thin"><color rgb="FFE2E8F0"/></left>
      <right style="thin"><color rgb="FFE2E8F0"/></right>
      <top style="thin"><color rgb="FFE2E8F0"/></top>
      <bottom style="thin"><color rgb="FFE2E8F0"/></bottom>
    </border>
  </borders>
  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
  <cellXfs count="3">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">
      <alignment horizontal="center" vertical="center" wrapText="1"/>
    </xf>
    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1">
      <alignment vertical="center"/>
    </xf>
  </cellXfs>
</styleSheet>');

        // 6. Build Shared Strings
        $strings = [];
        $stringIndexMap = [];
        $addString = function (string $val) use (&$strings, &$stringIndexMap): int {
            if (isset($stringIndexMap[$val])) {
                return $stringIndexMap[$val];
            }
            $idx = count($strings);
            $strings[] = $val;
            $stringIndexMap[$val] = $idx;

            return $idx;
        };

        // Header indices
        $headerIndices = [];
        foreach ($headers as $h) {
            $headerIndices[] = $addString($h);
        }

        // Data indices
        $dataRowsIndices = [];
        foreach ($rows as $row) {
            $rowIndices = [];
            foreach ($row as $cell) {
                $rowIndices[] = $addString((string) $cell);
            }
            $dataRowsIndices[] = $rowIndices;
        }

        // Write xl/sharedStrings.xml
        $sstXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.count($strings).'" uniqueCount="'.count($strings).'">';
        foreach ($strings as $str) {
            $sstXml .= '<si><t>'.htmlspecialchars($str, ENT_XML1, 'UTF-8').'</t></si>';
        }
        $sstXml .= '</sst>';
        $zip->addFromString('xl/sharedStrings.xml', $sstXml);

        // 7. Write xl/worksheets/sheet1.xml
        $colsXml = '<cols>';
        foreach ($columnWidths as $i => $width) {
            $colNum = $i + 1;
            $colsXml .= '<col min="'.$colNum.'" max="'.$colNum.'" width="'.$width.'" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        $sheetDataXml = '<sheetData>';
        // Row 1: Header
        $sheetDataXml .= '<row r="1" ht="28" customHeight="1">';
        foreach ($headerIndices as $cIndex => $sIdx) {
            $cellRef = $this->columnLetter($cIndex).'1';
            $sheetDataXml .= '<c r="'.$cellRef.'" s="1" t="s"><v>'.$sIdx.'</v></c>';
        }
        $sheetDataXml .= '</row>';

        // Rows 2..N: Samples
        $rowNum = 2;
        foreach ($dataRowsIndices as $rowCells) {
            $sheetDataXml .= '<row r="'.$rowNum.'" ht="22" customHeight="1">';
            foreach ($rowCells as $cIndex => $sIdx) {
                $cellRef = $this->columnLetter($cIndex).$rowNum;
                $sheetDataXml .= '<c r="'.$cellRef.'" s="2" t="s"><v>'.$sIdx.'</v></c>';
            }
            $sheetDataXml .= '</row>';
            $rowNum++;
        }
        $sheetDataXml .= '</sheetData>';

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <sheetViews><sheetView tabSelected="1" workbookViewId="0"/></sheetViews>
  <sheetFormatPr defaultRowHeight="20"/>
  '.$colsXml.'
  '.$sheetDataXml.'
</worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);

        $zip->close();

        return $tmp;
    }

    private function columnLetter(int $index): string
    {
        $letter = '';
        while ($index >= 0) {
            $letter = chr(($index % 26) + 65).$letter;
            $index = intdiv($index, 26) - 1;
        }

        return $letter;
    }
}
