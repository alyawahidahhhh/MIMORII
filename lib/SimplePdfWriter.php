<?php
/**
 * Pure PHP PDF 1.4 Binary Writer untuk Laporan Resmi MIMORII
 * Tanpa Composer / library eksternal. Menggunakan Helvetica + FlateDecode (zlib).
 */

class SimplePdfWriter
{
    private $pages = [];
    private $currentPage = -1;
    private $pageWidth = 595.28;  // A4 portrait points
    private $pageHeight = 841.89;
    private $marginLeft = 38;
    private $marginRight = 38;
    private $marginTop = 38;
    private $marginBottom = 42;
    private $y = 38;
    private $footerText = 'Sistem Biaya Produksi MIMORII';

    public function __construct($orientation = 'P', $footerText = '')
    {
        if (strtoupper($orientation) === 'L') {
            $this->pageWidth = 841.89;
            $this->pageHeight = 595.28;
        }
        if ($footerText !== '') {
            $this->footerText = $this->toPdfText($footerText);
        }
        $this->addPage();
    }

    public function addPage()
    {
        $this->pages[] = '';
        $this->currentPage = count($this->pages) - 1;
        $this->y = $this->marginTop;
    }

    public function getContentWidth()
    {
        return $this->pageWidth - $this->marginLeft - $this->marginRight;
    }

    private function pdfY($topY)
    {
        return $this->pageHeight - $topY;
    }

    private function append($cmd)
    {
        $this->pages[$this->currentPage] .= $cmd . "\n";
    }

    /**
     * Konversi UTF-8 ke WinAnsi/Latin-1 yang aman untuk font Helvetica PDF Type 1
     */
    private function toPdfText($text)
    {
        $str = (string)$text;
        // Ganti simbol umum agar tidak hilang/rusak
        $replacements = [
            '✅' => '[OK]',
            '❌' => '[DITOLAK]',
            '⏳' => '[MENUNGGU]',
            '📝' => '[DRAFT]',
            '•' => '-',
            '–' => '-',
            '—' => '-',
            '“' => '"',
            '”' => '"',
            '’' => "'",
            '‘' => "'",
        ];
        $str = strtr($str, $replacements);
        // Hapus emoji 4-byte agar tidak memunculkan karakter aneh
        $str = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $str);
        $str = preg_replace('/\s+/', ' ', trim($str));
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $str);
            if ($converted !== false) {
                $str = $converted;
            }
        }
        return $str;
    }

    private function escapePdfStr($str)
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $str);
    }

    private function setFillRgb($r, $g, $b)
    {
        $this->append(sprintf('%.3f %.3f %.3f rg', $r / 255, $g / 255, $b / 255));
    }

    private function setStrokeRgb($r, $g, $b)
    {
        $this->append(sprintf('%.3f %.3f %.3f RG', $r / 255, $g / 255, $b / 255));
    }

    private function drawRect($x, $topY, $w, $h, $fillRgb = null, $strokeRgb = null, $lineWidth = 0.6)
    {
        $y = $this->pageHeight - $topY - $h;
        $this->append(sprintf('%.2f w', $lineWidth));
        if ($fillRgb !== null && $strokeRgb !== null) {
            $this->setFillRgb($fillRgb[0], $fillRgb[1], $fillRgb[2]);
            $this->setStrokeRgb($strokeRgb[0], $strokeRgb[1], $strokeRgb[2]);
            $this->append(sprintf('%.2f %.2f %.2f %.2f re B', $x, $y, $w, $h));
        } elseif ($fillRgb !== null) {
            $this->setFillRgb($fillRgb[0], $fillRgb[1], $fillRgb[2]);
            $this->append(sprintf('%.2f %.2f %.2f %.2f re f', $x, $y, $w, $h));
        } elseif ($strokeRgb !== null) {
            $this->setStrokeRgb($strokeRgb[0], $strokeRgb[1], $strokeRgb[2]);
            $this->append(sprintf('%.2f %.2f %.2f %.2f re S', $x, $y, $w, $h));
        }
    }

    private function drawText($x, $baselineTopY, $text, $size = 10, $bold = false, $rgb = [15, 23, 42])
    {
        $font = $bold ? 'F2' : 'F1';
        $safe = $this->escapePdfStr($this->toPdfText($text));
        $y = $this->pdfY($baselineTopY);
        $this->setFillRgb($rgb[0], $rgb[1], $rgb[2]);
        $this->append(sprintf('BT /%s %.1f Tf %.2f %.2f Td (%s) Tj ET', $font, $size, $x, $y, $safe));
    }

    private function textWidth($text, $size = 10, $bold = false)
    {
        // Estimasi lebar karakter Helvetica yang akurat untuk wrapping dan right-alignment
        $clean = $this->toPdfText($text);
        $len = strlen($clean);
        $factor = $bold ? 0.54 : 0.49;
        return $len * $size * $factor;
    }

    private function wrapLines($text, $maxWidth, $size = 9.5, $bold = false)
    {
        $clean = $this->toPdfText($text);
        if ($clean === '') {
            return [''];
        }
        $words = explode(' ', $clean);
        $lines = [];
        $current = '';
        foreach ($words as $word) {
            $candidate = $current === '' ? $word : ($current . ' ' . $word);
            if ($this->textWidth($candidate, $size, $bold) <= $maxWidth) {
                $current = $candidate;
            } else {
                if ($current !== '') {
                    $lines[] = $current;
                }
                $current = $word;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }
        return empty($lines) ? [''] : $lines;
    }

    private function ensureSpace($neededHeight)
    {
        if ($this->y + $neededHeight > $this->pageHeight - $this->marginBottom) {
            $this->addPage();
            return true;
        }
        return false;
    }

    public function addHeaderBar($title, $subtitle = '', $rightLabel = '')
    {
        $w = $this->getContentWidth();
        $h = 54;
        $this->drawRect($this->marginLeft, $this->y, $w, $h, [29, 78, 216], null);
        $this->drawText($this->marginLeft + 14, $this->y + 23, $title, 15, true, [255, 255, 255]);
        if ($subtitle !== '') {
            $this->drawText($this->marginLeft + 14, $this->y + 40, $subtitle, 9.5, false, [219, 234, 254]);
        }
        if ($rightLabel !== '') {
            $rw = $this->textWidth($rightLabel, 9.5, true);
            $this->drawText($this->marginLeft + $w - $rw - 14, $this->y + 24, $rightLabel, 9.5, true, [255, 255, 255]);
        }
        $this->y += $h + 14;
    }

    public function addSectionTitle($title)
    {
        $this->ensureSpace(26);
        $w = $this->getContentWidth();
        $this->drawRect($this->marginLeft, $this->y, $w, 20, [239, 246, 255], [191, 219, 254], 0.6);
        $this->drawText($this->marginLeft + 8, $this->y + 13.5, $title, 10, true, [30, 58, 138]);
        $this->y += 25;
    }

    public function addKeyValueGrid(array $pairs)
    {
        $w = $this->getContentWidth();
        $colW = $w / 2;
        $rows = array_chunk($pairs, 2);
        foreach ($rows as $pairRow) {
            $this->ensureSpace(22);
            foreach ($pairRow as $i => $item) {
                $x = $this->marginLeft + ($i * $colW);
                $this->drawRect($x, $this->y, $colW, 20, [255, 255, 255], [226, 232, 240], 0.5);
                $this->drawText($x + 6, $this->y + 13, ($item[0] ?? '') . ':', 8.5, true, [71, 85, 105]);
                $valX = $x + 102;
                $this->drawText($valX, $this->y + 13, $item[1] ?? '-', 9, false, [15, 23, 42]);
            }
            $this->y += 20;
        }
        $this->y += 10;
    }

    public function addTable(array $headers, array $rows, array $widths, array $aligns = [], array $totalRow = [])
    {
        $drawHeader = function () use ($headers, $widths, $aligns) {
            $x = $this->marginLeft;
            $h = 21;
            foreach ($headers as $i => $head) {
                $cw = $widths[$i];
                $this->drawRect($x, $this->y, $cw, $h, [29, 78, 216], [29, 78, 216], 0.5);
                $align = $aligns[$i] ?? 'L';
                $tw = $this->textWidth($head, 8.5, true);
                $tx = $align === 'R' ? ($x + $cw - $tw - 5) : ($x + 5);
                $this->drawText($tx, $this->y + 13.5, $head, 8.5, true, [255, 255, 255]);
                $x += $cw;
            }
            $this->y += $h;
        };

        $this->ensureSpace(42);
        $drawHeader();

        if (empty($rows)) {
            $totalW = array_sum($widths);
            $this->drawRect($this->marginLeft, $this->y, $totalW, 20, [255, 255, 255], [203, 213, 225], 0.5);
            $this->drawText($this->marginLeft + 8, $this->y + 13, 'Tidak ada data untuk ditampilkan.', 8.5, false, [100, 116, 139]);
            $this->y += 24;
            return;
        }

        foreach ($rows as $rIdx => $row) {
            $wrappedCols = [];
            $maxLines = 1;
            foreach ($widths as $i => $cw) {
                $lines = $this->wrapLines($row[$i] ?? '', $cw - 10, 8.5, false);
                $wrappedCols[$i] = $lines;
                if (count($lines) > $maxLines) {
                    $maxLines = count($lines);
                }
            }
            $rowH = max(18, $maxLines * 11 + 7);
            if ($this->ensureSpace($rowH)) {
                $drawHeader();
            }

            $fill = ($rIdx % 2 === 1) ? [248, 250, 252] : [255, 255, 255];
            $x = $this->marginLeft;
            foreach ($widths as $i => $cw) {
                $this->drawRect($x, $this->y, $cw, $rowH, $fill, [203, 213, 225], 0.4);
                $align = $aligns[$i] ?? 'L';
                foreach ($wrappedCols[$i] as $lIdx => $lineText) {
                    $tw = $this->textWidth($lineText, 8.5, false);
                    $tx = $align === 'R' ? ($x + $cw - $tw - 5) : ($x + 5);
                    $this->drawText($tx, $this->y + 12 + ($lIdx * 11), $lineText, 8.5, false, [15, 23, 42]);
                }
                $x += $cw;
            }
            $this->y += $rowH;
        }

        if (!empty($totalRow)) {
            $this->ensureSpace(22);
            $x = $this->marginLeft;
            $h = 20;
            foreach ($widths as $i => $cw) {
                $this->drawRect($x, $this->y, $cw, $h, [219, 234, 254], [147, 197, 253], 0.6);
                $val = $totalRow[$i] ?? '';
                if ($val !== '') {
                    $align = $aligns[$i] ?? 'L';
                    $tw = $this->textWidth($val, 8.5, true);
                    $tx = $align === 'R' ? ($x + $cw - $tw - 5) : ($x + 5);
                    $this->drawText($tx, $this->y + 13, $val, 8.5, true, [30, 58, 138]);
                }
                $x += $cw;
            }
            $this->y += $h;
        }
        $this->y += 10;
    }

    public function addSummaryBox(array $items)
    {
        $w = $this->getContentWidth();
        $rowH = 20;
        $needed = count($items) * $rowH + 10;
        $this->ensureSpace($needed);

        foreach ($items as $idx => $item) {
            $isHighlight = !empty($item['highlight']);
            $fill = $isHighlight ? [219, 234, 254] : [248, 250, 252];
            $textColor = $isHighlight ? [30, 58, 138] : [15, 23, 42];
            $this->drawRect($this->marginLeft, $this->y, $w, $rowH, $fill, [191, 219, 254], 0.6);
            $this->drawText($this->marginLeft + 10, $this->y + 13.5, $item['label'], $isHighlight ? 10 : 9, $isHighlight, $textColor);
            $valText = $item['value'];
            $vw = $this->textWidth($valText, $isHighlight ? 10 : 9, true);
            $this->drawText($this->marginLeft + $w - $vw - 10, $this->y + 13.5, $valText, $isHighlight ? 10 : 9, true, $textColor);
            $this->y += $rowH;
        }
        $this->y += 12;
    }

    public function addApprovalBlock($status, $approverName, $approvedAt, $notes, $creatorName)
    {
        $this->ensureSpace(95);
        $w = $this->getContentWidth();
        $boxH = 82;
        $this->drawRect($this->marginLeft, $this->y, $w, $boxH, [248, 250, 252], [147, 197, 253], 0.7);
        $this->drawText($this->marginLeft + 10, $this->y + 15, 'STATUS PERSETUJUAN OWNER MIMORII', 9.5, true, [30, 58, 138]);
        $this->drawText($this->marginLeft + 10, $this->y + 30, 'Status: ' . $status, 9, true, [15, 23, 42]);
        $this->drawText($this->marginLeft + 10, $this->y + 44, 'Disetujui / Diperiksa Oleh: ' . ($approverName ?: '-'), 8.5, false, [51, 65, 85]);
        $this->drawText($this->marginLeft + 10, $this->y + 57, 'Tanggal & Jam Persetujuan: ' . ($approvedAt ?: '-'), 8.5, false, [51, 65, 85]);
        $noteLines = $this->wrapLines('Catatan Owner: ' . ($notes ?: '-'), $w - 200, 8.5, false);
        $this->drawText($this->marginLeft + 10, $this->y + 70, $noteLines[0], 8.5, false, [71, 85, 105]);

        $rightX = $this->marginLeft + $w - 170;
        $this->drawText($rightX, $this->y + 30, 'Disusun Oleh (Staff):', 8.5, false, [71, 85, 105]);
        $this->drawText($rightX, $this->y + 44, $creatorName ?: '-', 9, true, [15, 23, 42]);
        $this->y += $boxH + 10;
    }

    public function buildBinary()
    {
        $totalPages = count($this->pages);
        // Tambahkan footer nomor halaman ke setiap halaman
        foreach ($this->pages as $idx => $content) {
            $pageNum = $idx + 1;
            $footerY = $this->pageHeight - 20;
            $leftTxt = $this->escapePdfStr($this->footerText . ' | Dicetak: ' . date('d/m/Y H:i') . ' WIB');
            $rightTxt = $this->escapePdfStr("Halaman {$pageNum} dari {$totalPages}");
            $rw = $this->textWidth($rightTxt, 8, false);
            $footerCmd = sprintf(
                "0.75 w 0.80 0.85 0.91 RG %.2f %.2f m %.2f %.2f l S\n"
                . "0.39 0.45 0.55 rg BT /F1 8.0 Tf %.2f %.2f Td (%s) Tj ET\n"
                . "BT /F1 8.0 Tf %.2f %.2f Td (%s) Tj ET\n",
                $this->marginLeft,
                $this->pdfY($footerY - 10),
                $this->pageWidth - $this->marginRight,
                $this->pdfY($footerY - 10),
                $this->marginLeft,
                $this->pdfY($footerY),
                $leftTxt,
                $this->pageWidth - $this->marginRight - $rw,
                $this->pdfY($footerY),
                $rightTxt
            );
            $this->pages[$idx] = $content . $footerCmd;
        }

        // Susun objek PDF
        $objects = [];
        // 1: Catalog, 2: Pages, 3: Helvetica, 4: Helvetica-Bold
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";

        $pageIds = [];
        $nextId = 5;
        foreach ($this->pages as $streamContent) {
            $pageId = $nextId++;
            $contentId = $nextId++;
            $pageIds[] = $pageId . ' 0 R';

            $compressed = function_exists('gzcompress') ? gzcompress($streamContent) : false;
            if ($compressed !== false) {
                $objects[$contentId] = "<< /Length " . strlen($compressed) . " /Filter /FlateDecode >>\nstream\n" . $compressed . "\nendstream";
            } else {
                $objects[$contentId] = "<< /Length " . strlen($streamContent) . " >>\nstream\n" . $streamContent . "\nendstream";
            }

            $objects[$pageId] = sprintf(
                "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>",
                $this->pageWidth,
                $this->pageHeight,
                $contentId
            );
        }

        $objects[2] = "<< /Type /Pages /Kids [" . implode(' ', $pageIds) . "] /Count " . count($pageIds) . " >>";
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $maxId = max(array_keys($objects));
        $pdf .= "xref\n0 " . ($maxId + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $maxId; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size " . ($maxId + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n" . $xrefOffset . "\n%%EOF";

        return $pdf;
    }

    public function download($filename)
    {
        $binary = $this->buildBinary();
        $safeName = preg_replace('/[^A-Za-z0-9_\\-\\.]/', '_', $filename);
        if (substr(strtolower($safeName), -4) !== '.pdf') {
            $safeName .= '.pdf';
        }
        if (ob_get_length()) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Content-Length: ' . strlen($binary));
        header('Cache-Control: max-age=0');
        echo $binary;
        exit;
    }
}
