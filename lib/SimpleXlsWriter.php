<?php
/**
 * Pure PHP .xls Generator (SpreadsheetML 2003 XML)
 * Kompatibel penuh dengan Microsoft Excel (.xls) dan LibreOffice Calc.
 */

class SimpleXlsWriter
{
    private $sheets = [];

    public function addSheet($name, array $rows)
    {
        $cleanName = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', '', (string)$name);
        $cleanName = mb_substr(trim($cleanName) ?: 'Sheet', 0, 31, 'UTF-8');
        $this->sheets[] = [
            'name' => $cleanName,
            'rows' => $rows,
        ];
    }

    public function render()
    {
        if (empty($this->sheets)) {
            $this->addSheet('Data', []);
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>' . "\n";
        $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"' . "\n";
        $xml .= ' xmlns:o="urn:schemas-microsoft-com:office:office"' . "\n";
        $xml .= ' xmlns:x="urn:schemas-microsoft-com:office:excel"' . "\n";
        $xml .= ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n";
        $xml .= '<Styles>'
            . '<Style ss:ID="Default" ss:Name="Normal"><Alignment ss:Vertical="Center"/><Font ss:FontName="Calibri" ss:Size="11" ss:Color="#0F172A"/></Style>'
            . '<Style ss:ID="s1"><Font ss:FontName="Calibri" ss:Size="15" ss:Bold="1" ss:Color="#1E3A8A"/></Style>'
            . '<Style ss:ID="s2"><Font ss:FontName="Calibri" ss:Size="10" ss:Color="#475569"/></Style>'
            . '<Style ss:ID="s3"><Alignment ss:Vertical="Center" ss:WrapText="1"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/></Borders><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#1D4ED8" ss:Pattern="Solid"/></Style>'
            . '<Style ss:ID="s4"><Alignment ss:Vertical="Center" ss:WrapText="1"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/></Borders></Style>'
            . '<Style ss:ID="s5"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/></Borders><NumberFormat ss:Format="&quot;Rp &quot;#,##0"/></Style>'
            . '<Style ss:ID="s6"><Alignment ss:Vertical="Center"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/></Borders><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#1E3A8A"/><Interior ss:Color="#DBEAFE" ss:Pattern="Solid"/></Style>'
            . '<Style ss:ID="s7"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/></Borders><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#1E3A8A"/><Interior ss:Color="#DBEAFE" ss:Pattern="Solid"/><NumberFormat ss:Format="&quot;Rp &quot;#,##0"/></Style>'
            . '<Style ss:ID="s8"><Alignment ss:Vertical="Center"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/></Borders><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#1E3A8A"/><Interior ss:Color="#EFF6FF" ss:Pattern="Solid"/></Style>'
            . '<Style ss:ID="s9"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/></Borders><NumberFormat ss:Format="#,##0.##"/></Style>'
            . '</Styles>' . "\n";

        foreach ($this->sheets as $sheet) {
            $xml .= '<Worksheet ss:Name="' . htmlspecialchars($sheet['name'], ENT_XML1 | ENT_COMPAT, 'UTF-8') . '">' . "\n";
            $xml .= '<Table>' . "\n";
            foreach ($sheet['rows'] as $row) {
                $xml .= '<Row>';
                if (is_array($row)) {
                    foreach ($row as $cell) {
                        if (is_array($cell)) {
                            $val = $cell['v'] ?? '';
                            $s = (int)($cell['s'] ?? 0);
                            $t = $cell['t'] ?? (is_int($val) || is_float($val) ? 'n' : 's');
                        } else {
                            $val = $cell;
                            $s = 0;
                            $t = (is_int($val) || is_float($val)) ? 'n' : 's';
                        }
                        $styleAttr = $s > 0 ? ' ss:StyleID="s' . $s . '"' : '';
                        if ($t === 'n' && is_numeric($val)) {
                            $xml .= '<Cell' . $styleAttr . '><Data ss:Type="Number">' . (0 + $val) . '</Data></Cell>';
                        } else {
                            $clean = preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string)$val);
                            $xml .= '<Cell' . $styleAttr . '><Data ss:Type="String">' . htmlspecialchars($clean, ENT_XML1 | ENT_COMPAT, 'UTF-8') . '</Data></Cell>';
                        }
                    }
                }
                $xml .= '</Row>' . "\n";
            }
            $xml .= '</Table>' . "\n";
            $xml .= '</Worksheet>' . "\n";
        }
        $xml .= '</Workbook>';
        return $xml;
    }

    public function download($filename)
    {
        $content = $this->render();
        $safeName = preg_replace('/[^A-Za-z0-9_\\-\\.]/', '_', $filename);
        if (substr(strtolower($safeName), -4) !== '.xls') {
            $safeName .= '.xls';
        }
        if (ob_get_length()) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: max-age=0');
        echo $content;
        exit;
    }
}
