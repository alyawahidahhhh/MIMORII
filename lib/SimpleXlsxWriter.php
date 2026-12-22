<?php
/**
 * Pure PHP .xlsx Generator (Office Open XML) menggunakan ZipArchive
 * Tidak memerlukan Composer atau library eksternal.
 */

class SimpleXlsxWriter
{
    private $sheets = [];

    /**
     * Menambahkan sheet baru.
     * Setiap row adalah array sel. Sel dapat berupa scalar (string/int/float)
     * atau array ['v' => value, 's' => styleIndex, 't' => 's'|'n'].
     */
    public function addSheet($name, array $rows, array $colWidths = [])
    {
        $cleanName = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', '', (string)$name);
        $cleanName = mb_substr(trim($cleanName) ?: 'Sheet', 0, 31, 'UTF-8');
        $this->sheets[] = [
            'name' => $cleanName,
            'rows' => $rows,
            'colWidths' => $colWidths,
        ];
    }

    public function saveToFile($filePath)
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Ekstensi PHP ZipArchive diperlukan untuk membuat file .xlsx.');
        }

        if (empty($this->sheets)) {
            $this->addSheet('Data', []);
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip XLSX sementara.');
        }

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml());
        $zip->addFromString('xl/styles.xml', $this->buildStylesXml());

        foreach ($this->sheets as $index => $sheet) {
            $sheetNum = $index + 1;
            $zip->addFromString("xl/worksheets/sheet{$sheetNum}.xml", $this->buildSheetXml($sheet));
        }

        $zip->close();
    }

    public function download($filename)
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'mmr_xlsx_');
        if ($tmpFile === false) {
            throw new RuntimeException('Tidak dapat membuat file sementara.');
        }
        $this->saveToFile($tmpFile);

        $safeName = preg_replace('/[^A-Za-z0-9_\\-\\.]/', '_', $filename);
        if (substr(strtolower($safeName), -5) !== '.xlsx') {
            $safeName .= '.xlsx';
        }

        if (ob_get_length()) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Content-Length: ' . filesize($tmpFile));
        header('Cache-Control: max-age=0');
        readfile($tmpFile);
        @unlink($tmpFile);
        exit;
    }

    private function xmlEscape($str)
    {
        // Hapus karakter kontrol XML ilegal selain tab/newline/CR
        $clean = preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string)$str);
        return htmlspecialchars($clean, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }

    private function colLetter($colIndex)
    {
        $letter = '';
        $n = (int)$colIndex;
        while ($n >= 0) {
            $letter = chr(65 + ($n % 26)) . $letter;
            $n = intdiv($n, 26) - 1;
        }
        return $letter;
    }

    private function buildContentTypesXml()
    {
        $overrides = '';
        foreach ($this->sheets as $i => $s) {
            $num = $i + 1;
            $overrides .= '<Override PartName="/xl/worksheets/sheet' . $num . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $overrides
            . '</Types>';
    }

    private function buildRootRelsXml()
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function buildWorkbookRelsXml()
    {
        $rels = '';
        foreach ($this->sheets as $i => $s) {
            $num = $i + 1;
            $rels .= '<Relationship Id="rId' . $num . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $num . '.xml"/>';
        }
        $styleId = count($this->sheets) + 1;
        $rels .= '<Relationship Id="rId' . $styleId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $rels
            . '</Relationships>';
    }

    private function buildWorkbookXml()
    {
        $sheetsXml = '';
        foreach ($this->sheets as $i => $s) {
            $num = $i + 1;
            $sheetsXml .= '<sheet name="' . $this->xmlEscape($s['name']) . '" sheetId="' . $num . '" r:id="rId' . $num . '"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheetsXml . '</sheets>'
            . '</workbook>';
    }

    /**
     * Style indices:
     * 0 = Default
     * 1 = Judul Utama (Biru tua besar bold)
     * 2 = Subjudul / Info (Abu-abu)
     * 3 = Header Tabel (Latar Biru #1D4ED8, Teks Putih Bold, Border)
     * 4 = Sel Data Teks (Border)
     * 5 = Sel Data Rupiah (#,##0, Border)
     * 6 = Baris Total Teks (Latar Biru Muda #DBEAFE, Bold, Border)
     * 7 = Baris Total Rupiah (Latar Biru Muda #DBEAFE, Bold, Border)
     * 8 = Header Seksi (Latar Biru Sangat Muda #EFF6FF, Teks Biru Bold)
     * 9 = Sel Data Angka Desimal (#,##0.##, Border)
     */
    private function buildStylesXml()
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="2">'
            . '<numFmt numFmtId="164" formatCode="&quot;Rp &quot;#,##0"/>'
            . '<numFmt numFmtId="165" formatCode="#,##0.##"/>'
            . '</numFmts>'
            . '<fonts count="5">'
            . '<font><sz val="11"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="15"/><color rgb="FF1E3A8A"/><name val="Calibri"/></font>'
            . '<font><sz val="10"/><color rgb="FF475569"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FF1E3A8A"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="5">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1D4ED8"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFDBEAFE"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFEFF6FF"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="10">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="3" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="4" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="4" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="4" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';
    }

    private function buildSheetXml($sheet)
    {
        $rows = $sheet['rows'];
        $colWidths = $sheet['colWidths'];

        // Hitung lebar kolom otomatis jika tidak disediakan
        $maxCols = 0;
        $computedWidths = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $cCount = count($row);
            if ($cCount > $maxCols) {
                $maxCols = $cCount;
            }
            foreach (array_values($row) as $ci => $cell) {
                $val = is_array($cell) ? ($cell['v'] ?? '') : $cell;
                $len = mb_strlen((string)$val, 'UTF-8') + 4;
                if (!isset($computedWidths[$ci]) || $len > $computedWidths[$ci]) {
                    $computedWidths[$ci] = min(48, max(12, $len));
                }
            }
        }

        $colsXml = '';
        if ($maxCols > 0) {
            $colsXml .= '<cols>';
            for ($i = 0; $i < $maxCols; $i++) {
                $w = $colWidths[$i] ?? ($computedWidths[$i] ?? 16);
                $colNum = $i + 1;
                $colsXml .= '<col min="' . $colNum . '" max="' . $colNum . '" width="' . $w . '" customWidth="1"/>';
            }
            $colsXml .= '</cols>';
        }

        $sheetDataXml = '<sheetData>';
        foreach ($rows as $rIdx => $row) {
            $rowNum = $rIdx + 1;
            if (empty($row)) {
                $sheetDataXml .= '<row r="' . $rowNum . '"/>';
                continue;
            }
            $sheetDataXml .= '<row r="' . $rowNum . '">';
            foreach (array_values($row) as $cIdx => $cell) {
                $ref = $this->colLetter($cIdx) . $rowNum;
                if (is_array($cell)) {
                    $val = $cell['v'] ?? '';
                    $style = (int)($cell['s'] ?? 0);
                    $type = $cell['t'] ?? (is_int($val) || is_float($val) ? 'n' : 's');
                } else {
                    $val = $cell;
                    $style = 0;
                    $type = (is_int($val) || is_float($val)) ? 'n' : 's';
                }

                if ($type === 'n' && is_numeric($val)) {
                    $sheetDataXml .= '<c r="' . $ref . '" s="' . $style . '"><v>' . (0 + $val) . '</v></c>';
                } else {
                    $sheetDataXml .= '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">' . $this->xmlEscape((string)$val) . '</t></is></c>';
                }
            }
            $sheetDataXml .= '</row>';
        }
        $sheetDataXml .= '</sheetData>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $colsXml
            . $sheetDataXml
            . '</worksheet>';
    }
}
