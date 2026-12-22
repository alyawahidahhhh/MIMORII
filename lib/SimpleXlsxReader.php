<?php
/**
 * Pure PHP Reader untuk file .xlsx, .xls (SpreadsheetML XML / HTML Table), dan .csv
 */

class SimpleXlsxReader
{
    public static function parseFile($filePath, $originalName = '')
    {
        if (!is_file($filePath)) {
            throw new RuntimeException('File upload tidak ditemukan.');
        }

        $ext = strtolower(pathinfo($originalName ?: $filePath, PATHINFO_EXTENSION));
        $head = file_get_contents($filePath, false, null, 0, 512);

        // Deteksi ZIP (.xlsx)
        if ($ext === 'xlsx' || substr($head, 0, 2) === 'PK') {
            return self::parseXlsx($filePath);
        }

        // Deteksi SpreadsheetML XML (.xls) atau HTML table (.xls)
        if ($ext === 'xls' || stripos($head, '<?xml') !== false || stripos($head, '<html') !== false || stripos($head, '<table') !== false) {
            if (substr($head, 0, 8) === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
                throw new RuntimeException('Format .xls biner lama (Excel 97-2003 BIFF) tidak didukung tanpa ekstensi tambahan. Silakan simpan ulang sebagai .xlsx atau .csv, atau gunakan Template .xlsx dari aplikasi.');
            }
            if (stripos($head, '<Workbook') !== false || stripos($head, '<?xml') !== false) {
                return self::parseSpreadsheetMl($filePath);
            }
            if (stripos($head, '<table') !== false || stripos($head, '<html') !== false) {
                return self::parseHtmlTable($filePath);
            }
        }

        // Fallback CSV
        if ($ext === 'csv' || $ext === 'txt') {
            return self::parseCsv($filePath);
        }

        // Coba SpreadsheetML lalu CSV sebagai fallback
        if (stripos($head, '<Workbook') !== false) {
            return self::parseSpreadsheetMl($filePath);
        }
        return self::parseCsv($filePath);
    }

    private static function parseXlsx($filePath)
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak tersedia untuk membaca file .xlsx.');
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('File .xlsx tidak valid atau rusak.');
        }

        // Baca sharedStrings jika ada
        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssXml !== false) {
            $sx = @simplexml_load_string($ssXml);
            if ($sx !== false) {
                foreach ($sx->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string)$si->t;
                    } else {
                        $text = '';
                        foreach ($si->r as $r) {
                            $text .= (string)$r->t;
                        }
                        $sharedStrings[] = $text;
                    }
                }
            }
        }

        // Temukan sheet pertama
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheetXml === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name)) {
                    $sheetXml = $zip->getFromName($name);
                    break;
                }
            }
        }
        $zip->close();

        if ($sheetXml === false) {
            throw new RuntimeException('Worksheet tidak ditemukan di dalam file .xlsx.');
        }

        $sx = @simplexml_load_string($sheetXml);
        if ($sx === false || !isset($sx->sheetData)) {
            throw new RuntimeException('Struktur XML worksheet .xlsx tidak dapat dibaca.');
        }

        $rows = [];
        foreach ($sx->sheetData->row as $rowNode) {
            $rowArr = [];
            $fallbackCol = 0;
            foreach ($rowNode->c as $cell) {
                $ref = (string)$cell['r'];
                $colIdx = $ref !== '' ? self::colRefToIndex($ref) : $fallbackCol;
                $fallbackCol = $colIdx + 1;

                while (count($rowArr) < $colIdx) {
                    $rowArr[] = '';
                }

                $type = (string)$cell['t'];
                $val = '';
                if ($type === 's') {
                    $idx = (int)$cell->v;
                    $val = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    if (isset($cell->is->t)) {
                        $val = (string)$cell->is->t;
                    } elseif (isset($cell->is->r)) {
                        foreach ($cell->is->r as $r) {
                            $val .= (string)$r->t;
                        }
                    }
                } elseif ($type === 'b') {
                    $val = ((string)$cell->v === '1') ? '1' : '0';
                } else {
                    $val = isset($cell->v) ? (string)$cell->v : '';
                }
                $rowArr[$colIdx] = trim($val);
            }
            $rows[] = $rowArr;
        }

        return $rows;
    }

    private static function colRefToIndex($ref)
    {
        if (!preg_match('/^([A-Za-z]+)/', $ref, $m)) {
            return 0;
        }
        $letters = strtoupper($m[1]);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }
        return max(0, $index - 1);
    }

    private static function parseSpreadsheetMl($filePath)
    {
        $content = file_get_contents($filePath);
        // Hapus default namespace agar mudah dibaca SimpleXML
        $content = preg_replace('/\s+xmlns(:\w+)?="[^"]*"/', '', $content);
        $content = str_replace('ss:', '', $content);
        $sx = @simplexml_load_string($content);
        if ($sx === false) {
            throw new RuntimeException('File XML .xls tidak valid.');
        }

        $rows = [];
        $worksheet = $sx->Worksheet[0] ?? null;
        if (!$worksheet || !isset($worksheet->Table)) {
            return [];
        }
        foreach ($worksheet->Table->Row as $rowNode) {
            $rowArr = [];
            $colIdx = 0;
            foreach ($rowNode->Cell as $cell) {
                $attrIndex = isset($cell['Index']) ? ((int)$cell['Index'] - 1) : $colIdx;
                while (count($rowArr) < $attrIndex) {
                    $rowArr[] = '';
                }
                $rowArr[$attrIndex] = isset($cell->Data) ? trim((string)$cell->Data) : '';
                $colIdx = $attrIndex + 1;
            }
            $rows[] = $rowArr;
        }
        return $rows;
    }

    private static function parseHtmlTable($filePath)
    {
        $html = file_get_contents($filePath);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        $rows = [];
        foreach ($dom->getElementsByTagName('tr') as $tr) {
            $rowArr = [];
            foreach ($tr->childNodes as $cell) {
                if ($cell->nodeName === 'td' || $cell->nodeName === 'th') {
                    $rowArr[] = trim($cell->textContent);
                }
            }
            if (!empty($rowArr)) {
                $rows[] = $rowArr;
            }
        }
        return $rows;
    }

    private static function parseCsv($filePath)
    {
        $content = file_get_contents($filePath);
        // Hapus UTF-8 BOM jika ada
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = preg_split("/\r\n|\n|\r/", $content);
        $firstLine = $lines[0] ?? '';
        $delimiter = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';

        $rows = [];
        $fh = fopen('php://memory', 'r+');
        fwrite($fh, $content);
        rewind($fh);
        while (($data = fgetcsv($fh, 0, $delimiter)) !== false) {
            $rows[] = array_map('trim', $data);
        }
        fclose($fh);
        return $rows;
    }
}
