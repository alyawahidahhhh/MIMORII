<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/lib/SimpleXlsxWriter.php';
require_once __DIR__ . '/lib/SimpleXlsWriter.php';
require_once __DIR__ . '/lib/SimplePdfWriter.php';

require_login();
$pdo = db();
$settings = get_app_settings();

$type = $_GET['type'] ?? '';
$format = strtolower($_GET['format'] ?? 'xlsx');
if (!in_array($format, ['xlsx', 'xls', 'pdf'], true)) {
    $format = 'xlsx';
}

function send_spreadsheet($format, $filenameBase, $sheetName, array $rows, array $colWidths = [])
{
    if ($format === 'xls') {
        $writer = new SimpleXlsWriter();
        $writer->addSheet($sheetName, $rows);
        $writer->download($filenameBase . '.xls');
    } else {
        $writer = new SimpleXlsxWriter();
        $writer->addSheet($sheetName, $rows, $colWidths);
        $writer->download($filenameBase . '.xlsx');
    }
}

// 1. Template Import Bahan Baku
if ($type === 'template_materials') {
    $rows = [
        [
            ['v' => 'Kode', 's' => 3],
            ['v' => 'Nama Bahan', 's' => 3],
            ['v' => 'Kategori', 's' => 3],
            ['v' => 'Satuan', 's' => 3],
            ['v' => 'Harga Satuan', 's' => 3],
            ['v' => 'Stok Awal', 's' => 3],
            ['v' => 'Min Stok', 's' => 3],
            ['v' => 'Ikon', 's' => 3],
            ['v' => 'Supplier', 's' => 3],
            ['v' => 'Catatan', 's' => 3],
        ],
        [
            ['v' => '', 's' => 4],
            ['v' => 'Kacang Almond Slice', 's' => 4],
            ['v' => 'Perasa & Topping', 's' => 4],
            ['v' => 'kg', 's' => 4],
            ['v' => 145000, 's' => 5, 't' => 'n'],
            ['v' => 10, 's' => 9, 't' => 'n'],
            ['v' => 2, 's' => 9, 't' => 'n'],
            ['v' => '🥜', 's' => 4],
            ['v' => 'Toko Bahan Kue Jaya', 's' => 4],
            ['v' => 'Topping brownies crispy', 's' => 4],
        ],
    ];
    send_spreadsheet($format, 'Template_Import_Bahan_MIMORII', 'Template Bahan', $rows);
}

// 2. Template Import Produk
if ($type === 'template_products') {
    $rows = [
        [
            ['v' => 'Kode', 's' => 3],
            ['v' => 'Nama Produk', 's' => 3],
            ['v' => 'Kategori', 's' => 3],
            ['v' => 'Satuan', 's' => 3],
            ['v' => 'Harga Jual', 's' => 3],
            ['v' => 'Ikon', 's' => 3],
            ['v' => 'Deskripsi', 's' => 3],
        ],
        [
            ['v' => '', 's' => 4],
            ['v' => 'Stik Keju Renyah', 's' => 4],
            ['v' => 'Cemilan Gurih & Pedas', 's' => 4],
            ['v' => 'Pouch 150g', 's' => 4],
            ['v' => 16000, 's' => 5, 't' => 'n'],
            ['v' => '🧀', 's' => 4],
            ['v' => 'Stik keju panggang renyah gurih', 's' => 4],
        ],
    ];
    send_spreadsheet($format, 'Template_Import_Produk_MIMORII', 'Template Produk', $rows);
}

// 3. Export Master Bahan Baku
if ($type === 'materials') {
    $items = $pdo->query('SELECT * FROM raw_materials WHERE deleted_at IS NULL ORDER BY code ASC')->fetchAll();

    if ($format === 'pdf') {
        $pdf = new SimplePdfWriter('L', $settings['report_footer_note'] ?? '');
        $pdf->addHeaderBar('DATA MASTER BAHAN BAKU MIMORII', $settings['store_name'] . ' | Dicetak oleh ' . current_user()['full_name'], date('d/m/Y'));
        $tableRows = [];
        foreach ($items as $i => $m) {
            $tableRows[] = [
                (string)($i + 1),
                $m['code'],
                $m['name'],
                $m['category'],
                format_number($m['stock_qty']) . ' ' . $m['unit'],
                rupiah($m['unit_price']),
                $m['supplier'] ?: '-',
            ];
        }
        $pdf->addTable(
            ['No', 'Kode', 'Nama Bahan Baku', 'Kategori', 'Stok', 'Harga Satuan', 'Supplier'],
            $tableRows,
            [30, 70, 210, 120, 90, 110, 135],
            ['L', 'L', 'L', 'L', 'R', 'R', 'L']
        );
        $pdf->download('Data_Bahan_Baku_MIMORII_' . date('Ymd') . '.pdf');
    }

    $rows = [
        [['v' => 'DATA MASTER BAHAN BAKU - ' . strtoupper($settings['store_name']), 's' => 1]],
        [['v' => 'Diekspor pada ' . indo_date(date('Y-m-d H:i:s'), true), 's' => 2]],
        [],
        [
            ['v' => 'Kode', 's' => 3],
            ['v' => 'Ikon', 's' => 3],
            ['v' => 'Nama Bahan', 's' => 3],
            ['v' => 'Kategori', 's' => 3],
            ['v' => 'Satuan', 's' => 3],
            ['v' => 'Harga Satuan', 's' => 3],
            ['v' => 'Stok Saat Ini', 's' => 3],
            ['v' => 'Min Stok', 's' => 3],
            ['v' => 'Supplier', 's' => 3],
            ['v' => 'Catatan', 's' => 3],
        ],
    ];
    foreach ($items as $m) {
        $rows[] = [
            ['v' => $m['code'], 's' => 4],
            ['v' => $m['icon_emoji'], 's' => 4],
            ['v' => $m['name'], 's' => 4],
            ['v' => $m['category'], 's' => 4],
            ['v' => $m['unit'], 's' => 4],
            ['v' => (float)$m['unit_price'], 's' => 5, 't' => 'n'],
            ['v' => (float)$m['stock_qty'], 's' => 9, 't' => 'n'],
            ['v' => (float)$m['min_stock'], 's' => 9, 't' => 'n'],
            ['v' => $m['supplier'] ?: '-', 's' => 4],
            ['v' => $m['notes'] ?: '-', 's' => 4],
        ];
    }
    send_spreadsheet($format, 'Data_Bahan_Baku_MIMORII_' . date('Ymd'), 'Bahan Baku', $rows);
}

// 4. Export Master Produk
if ($type === 'products') {
    $items = $pdo->query("
        SELECT p.*, COALESCE(AVG(pb.hpp_per_unit), 0) AS avg_hpp
        FROM products p
        LEFT JOIN production_batches pb ON pb.product_id = p.id AND pb.deleted_at IS NULL
        WHERE p.deleted_at IS NULL
        GROUP BY p.id
        ORDER BY p.code ASC
    ")->fetchAll();

    if ($format === 'pdf') {
        $pdf = new SimplePdfWriter('L', $settings['report_footer_note'] ?? '');
        $pdf->addHeaderBar('DAFTAR PRODUK CEMILAN MIMORII', $settings['store_name'], date('d/m/Y'));
        $tableRows = [];
        foreach ($items as $i => $p) {
            $tableRows[] = [
                (string)($i + 1),
                $p['code'],
                $p['name'],
                $p['category'],
                $p['unit'],
                rupiah($p['avg_hpp']),
                rupiah($p['selling_price']),
            ];
        }
        $pdf->addTable(
            ['No', 'Kode', 'Nama Produk', 'Kategori', 'Kemasan', 'Rata-rata HPP', 'Harga Jual'],
            $tableRows,
            [30, 75, 220, 130, 100, 105, 105],
            ['L', 'L', 'L', 'L', 'L', 'R', 'R']
        );
        $pdf->download('Daftar_Produk_MIMORII_' . date('Ymd') . '.pdf');
    }

    $rows = [
        [['v' => 'DAFTAR PRODUK CEMILAN - ' . strtoupper($settings['store_name']), 's' => 1]],
        [['v' => 'Diekspor pada ' . indo_date(date('Y-m-d H:i:s'), true), 's' => 2]],
        [],
        [
            ['v' => 'Kode', 's' => 3],
            ['v' => 'Ikon', 's' => 3],
            ['v' => 'Nama Produk', 's' => 3],
            ['v' => 'Kategori', 's' => 3],
            ['v' => 'Satuan', 's' => 3],
            ['v' => 'Rata-rata HPP', 's' => 3],
            ['v' => 'Harga Jual', 's' => 3],
            ['v' => 'Deskripsi', 's' => 3],
        ],
    ];
    foreach ($items as $p) {
        $rows[] = [
            ['v' => $p['code'], 's' => 4],
            ['v' => $p['icon_emoji'], 's' => 4],
            ['v' => $p['name'], 's' => 4],
            ['v' => $p['category'], 's' => 4],
            ['v' => $p['unit'], 's' => 4],
            ['v' => (float)$p['avg_hpp'], 's' => 5, 't' => 'n'],
            ['v' => (float)$p['selling_price'], 's' => 5, 't' => 'n'],
            ['v' => $p['description'] ?: '-', 's' => 4],
        ];
    }
    send_spreadsheet($format, 'Daftar_Produk_MIMORII_' . date('Ymd'), 'Produk Cemilan', $rows);
}

// 5. Export Rekapitulasi Daftar Produksi
if ($type === 'productions') {
    $status = trim($_GET['status'] ?? '');
    $productId = (int)($_GET['product_id'] ?? 0);
    $sql = "
        SELECT pb.*, p.name AS product_name, p.unit AS product_unit
        FROM production_batches pb
        JOIN products p ON p.id = pb.product_id
        WHERE pb.deleted_at IS NULL
    ";
    $params = [];
    if ($status !== '') {
        $sql .= ' AND pb.approval_status = ?';
        $params[] = $status;
    }
    if ($productId > 0) {
        $sql .= ' AND pb.product_id = ?';
        $params[] = $productId;
    }
    $sql .= ' ORDER BY pb.production_date DESC, pb.id DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $batches = $stmt->fetchAll();

    $sumAll = 0;
    foreach ($batches as $b) $sumAll += (float)$b['total_production_cost'];

    if ($format === 'pdf') {
        $pdf = new SimplePdfWriter('L', $settings['report_footer_note'] ?? '');
        $pdf->addHeaderBar('REKAPITULASI LAPORAN BIAYA PRODUKSI MIMORII', $settings['store_name'], date('d/m/Y'));
        $tRows = [];
        foreach ($batches as $b) {
            $tRows[] = [
                $b['batch_code'],
                $b['product_name'],
                $b['production_period'],
                format_number($b['quantity_produced'], 0) . ' ' . $b['product_unit'],
                rupiah($b['total_material_cost']),
                rupiah($b['total_labor_cost']),
                rupiah($b['total_overhead_cost']),
                rupiah($b['total_production_cost']),
                rupiah($b['hpp_per_unit']),
                $b['approval_status'],
            ];
        }
        $pdf->addTable(
            ['Kode', 'Produk', 'Periode', 'Qty', 'Bahan Baku', 'Tenaga Kerja', 'Overhead', 'Total Biaya', 'HPP/Unit', 'Status'],
            $tRows,
            [92, 115, 95, 62, 72, 70, 68, 76, 62, 65],
            ['L', 'L', 'L', 'R', 'R', 'R', 'R', 'R', 'R', 'L'],
            ['TOTAL', '', '', '', '', '', '', rupiah($sumAll), '', '']
        );
        $pdf->download('Rekap_Biaya_Produksi_MIMORII_' . date('Ymd') . '.pdf');
    }

    $rows = [
        [['v' => 'REKAPITULASI BIAYA PRODUKSI - ' . strtoupper($settings['store_name']), 's' => 1]],
        [['v' => 'Diekspor pada ' . indo_date(date('Y-m-d H:i:s'), true), 's' => 2]],
        [],
        [
            ['v' => 'Kode Batch', 's' => 3],
            ['v' => 'Produk', 's' => 3],
            ['v' => 'Periode Produksi', 's' => 3],
            ['v' => 'Tanggal', 's' => 3],
            ['v' => 'Jumlah Output', 's' => 3],
            ['v' => 'Biaya Bahan Baku', 's' => 3],
            ['v' => 'Tenaga Kerja', 's' => 3],
            ['v' => 'Overhead Pabrik', 's' => 3],
            ['v' => 'Total Biaya Produksi', 's' => 3],
            ['v' => 'HPP / Unit', 's' => 3],
            ['v' => 'Status Persetujuan', 's' => 3],
            ['v' => 'Penyetuju', 's' => 3],
        ],
    ];
    foreach ($batches as $b) {
        $rows[] = [
            ['v' => $b['batch_code'], 's' => 4],
            ['v' => $b['product_name'], 's' => 4],
            ['v' => $b['production_period'], 's' => 4],
            ['v' => $b['production_date'], 's' => 4],
            ['v' => (float)$b['quantity_produced'], 's' => 9, 't' => 'n'],
            ['v' => (float)$b['total_material_cost'], 's' => 5, 't' => 'n'],
            ['v' => (float)$b['total_labor_cost'], 's' => 5, 't' => 'n'],
            ['v' => (float)$b['total_overhead_cost'], 's' => 5, 't' => 'n'],
            ['v' => (float)$b['total_production_cost'], 's' => 5, 't' => 'n'],
            ['v' => (float)$b['hpp_per_unit'], 's' => 5, 't' => 'n'],
            ['v' => $b['approval_status'], 's' => 4],
            ['v' => $b['approved_by_name'] ?: '-', 's' => 4],
        ];
    }
    send_spreadsheet($format, 'Rekap_Biaya_Produksi_MIMORII_' . date('Ymd'), 'Rekap Produksi', $rows);
}

// 6. Export Detail Laporan Biaya Produksi Tunggal (Output Akhir Utama)
if ($type === 'production_detail') {
    $id = (int)($_GET['id'] ?? 0);
    $stmt = $pdo->prepare("
        SELECT pb.*, p.name AS product_name, p.code AS product_code, p.category AS product_category, p.unit AS product_unit, p.selling_price
        FROM production_batches pb
        JOIN products p ON p.id = pb.product_id
        WHERE pb.id = ? AND pb.deleted_at IS NULL
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $b = $stmt->fetch();
    if (!$b) {
        set_flash('danger', 'Laporan produksi tidak ditemukan.');
        redirect(app_url('productions.php'));
    }

    $mats = $pdo->prepare('SELECT * FROM production_materials WHERE batch_id = ? ORDER BY id ASC');
    $mats->execute([$id]);
    $mats = $mats->fetchAll();

    $labs = $pdo->prepare('SELECT * FROM production_labor_costs WHERE batch_id = ? ORDER BY id ASC');
    $labs->execute([$id]);
    $labs = $labs->fetchAll();

    $ovhs = $pdo->prepare('SELECT * FROM production_overhead_costs WHERE batch_id = ? ORDER BY id ASC');
    $ovhs->execute([$id]);
    $ovhs = $ovhs->fetchAll();

    if ($format === 'pdf') {
        $pdf = new SimplePdfWriter('P', $settings['report_footer_note'] ?? '');
        $pdf->addHeaderBar(
            'LAPORAN BIAYA PRODUKSI MIMORII',
            $settings['store_name'] . ' | ' . $settings['store_address'],
            $b['batch_code']
        );

        $pdf->addSectionTitle('IDENTITAS PRODUK & PERIODE PRODUKSI');
        $pdf->addKeyValueGrid([
            ['Produk Cemilan', $b['product_name'] . ' (' . $b['product_code'] . ')'],
            ['Kategori', $b['product_category']],
            ['Periode Produksi', $b['production_period']],
            ['Tanggal Produksi', indo_date($b['production_date'])],
            ['Jumlah Dihasilkan', format_number($b['quantity_produced'], 0) . ' ' . $b['product_unit']],
            ['Harga Jual Standar', rupiah($b['selling_price']) . ' / ' . $b['product_unit']],
        ]);

        $pdf->addSectionTitle('1. RINCIAN PENGGUNAAN BAHAN BAKU LANGSUNG');
        $mRows = [];
        foreach ($mats as $i => $m) {
            $mRows[] = [
                (string)($i + 1),
                $m['material_code'],
                $m['material_name'],
                format_number($m['qty_used'], 3) . ' ' . $m['unit'],
                rupiah($m['unit_price']),
                rupiah($m['subtotal']),
            ];
        }
        $pdf->addTable(
            ['No', 'Kode', 'Nama Bahan Baku', 'Jumlah Pakai', 'Harga Satuan', 'Subtotal'],
            $mRows,
            [28, 62, 184, 80, 80, 85],
            ['L', 'L', 'L', 'R', 'R', 'R'],
            ['', '', 'Total Biaya Bahan Baku Langsung', '', '', rupiah($b['total_material_cost'])]
        );

        $pdf->addSectionTitle('2. BIAYA TENAGA KERJA LANGSUNG');
        $lRows = [];
        foreach ($labs as $i => $l) {
            $lRows[] = [
                (string)($i + 1),
                $l['role_name'],
                (string)$l['worker_count'] . ' org',
                format_number($l['work_duration']) . ' ' . $l['duration_unit'],
                rupiah($l['rate']),
                rupiah($l['subtotal']),
            ];
        }
        $pdf->addTable(
            ['No', 'Bagian / Pekerjaan', 'Pekerja', 'Durasi', 'Tarif', 'Subtotal'],
            $lRows,
            [28, 200, 56, 75, 75, 85],
            ['L', 'L', 'R', 'R', 'R', 'R'],
            ['', 'Total Biaya Tenaga Kerja Langsung', '', '', '', rupiah($b['total_labor_cost'])]
        );

        $pdf->addSectionTitle('3. BIAYA OVERHEAD PRODUKSI (PABRIK)');
        $oRows = [];
        foreach ($ovhs as $i => $o) {
            $oRows[] = [
                (string)($i + 1),
                $o['overhead_name'],
                $o['category'],
                $o['notes'] ?: '-',
                rupiah($o['amount']),
            ];
        }
        $pdf->addTable(
            ['No', 'Komponen Overhead', 'Kategori', 'Catatan', 'Nominal'],
            $oRows,
            [28, 175, 110, 121, 85],
            ['L', 'L', 'L', 'L', 'R'],
            ['', 'Total Biaya Overhead Produksi', '', '', rupiah($b['total_overhead_cost'])]
        );

        $pdf->addSectionTitle('4. REKAPITULASI HPP & PERSETUJUAN OWNER');
        $pdf->addSummaryBox([
            ['label' => 'Biaya Bahan Baku Langsung', 'value' => rupiah($b['total_material_cost'])],
            ['label' => 'Biaya Tenaga Kerja Langsung', 'value' => rupiah($b['total_labor_cost'])],
            ['label' => 'Biaya Overhead Produksi', 'value' => rupiah($b['total_overhead_cost'])],
            ['label' => 'TOTAL BIAYA PRODUKSI', 'value' => rupiah($b['total_production_cost']), 'highlight' => true],
            ['label' => 'HARGA POKOK PRODUKSI (HPP) PER UNIT (' . $b['product_unit'] . ')', 'value' => rupiah($b['hpp_per_unit']), 'highlight' => true],
        ]);

        $pdf->addApprovalBlock(
            $b['approval_status'],
            $b['approved_by_name'],
            $b['approved_at'] ? indo_date($b['approved_at'], true) : '-',
            $b['approval_notes'],
            $b['created_by_name']
        );

        $pdf->download('Laporan_Produksi_' . $b['batch_code'] . '.pdf');
    }

    // Format Excel (.xlsx / .xls) untuk Laporan Produksi Lengkap
    $rows = [
        [['v' => 'LAPORAN BIAYA PRODUKSI ' . strtoupper($settings['store_name']), 's' => 1]],
        [['v' => 'Kode Batch: ' . $b['batch_code'] . ' | Dicetak pada ' . indo_date(date('Y-m-d H:i:s'), true), 's' => 2]],
        [],
        [['v' => 'IDENTITAS PRODUK & PRODUKSI', 's' => 8], ['v' => '', 's' => 8], ['v' => '', 's' => 8], ['v' => '', 's' => 8], ['v' => '', 's' => 8], ['v' => '', 's' => 8]],
        [['v' => 'Produk Cemilan', 's' => 4], ['v' => $b['product_name'] . ' (' . $b['product_code'] . ')', 's' => 4], ['v' => 'Periode Produksi', 's' => 4], ['v' => $b['production_period'], 's' => 4], ['v' => 'Tanggal', 's' => 4], ['v' => indo_date($b['production_date']), 's' => 4]],
        [['v' => 'Jumlah Output', 's' => 4], ['v' => (float)$b['quantity_produced'], 's' => 9, 't' => 'n'], ['v' => 'Satuan', 's' => 4], ['v' => $b['product_unit'], 's' => 4], ['v' => 'Status Persetujuan', 's' => 4], ['v' => $b['approval_status'], 's' => 4]],
        [['v' => 'Disetujui Oleh', 's' => 4], ['v' => $b['approved_by_name'] ?: '-', 's' => 4], ['v' => 'Tanggal Persetujuan', 's' => 4], ['v' => $b['approved_at'] ? indo_date($b['approved_at'], true) : '-', 's' => 4], ['v' => 'Catatan Owner', 's' => 4], ['v' => $b['approval_notes'] ?: '-', 's' => 4]],
        [],
        [['v' => '1. RINCIAN PENGGUNAAN BAHAN BAKU LANGSUNG', 's' => 8]],
        [['v' => 'Kode', 's' => 3], ['v' => 'Nama Bahan Baku', 's' => 3], ['v' => 'Satuan', 's' => 3], ['v' => 'Jumlah Pakai', 's' => 3], ['v' => 'Harga Satuan', 's' => 3], ['v' => 'Subtotal', 's' => 3]],
    ];
    foreach ($mats as $m) {
        $rows[] = [
            ['v' => $m['material_code'], 's' => 4],
            ['v' => $m['material_name'], 's' => 4],
            ['v' => $m['unit'], 's' => 4],
            ['v' => (float)$m['qty_used'], 's' => 9, 't' => 'n'],
            ['v' => (float)$m['unit_price'], 's' => 5, 't' => 'n'],
            ['v' => (float)$m['subtotal'], 's' => 5, 't' => 'n'],
        ];
    }
    $rows[] = [['v' => 'Total Biaya Bahan Baku Langsung', 's' => 6], ['v' => '', 's' => 6], ['v' => '', 's' => 6], ['v' => '', 's' => 6], ['v' => '', 's' => 6], ['v' => (float)$b['total_material_cost'], 's' => 7, 't' => 'n']];

    $rows[] = [];
    $rows[] = [['v' => '2. BIAYA TENAGA KERJA LANGSUNG', 's' => 8]];
    $rows[] = [['v' => 'Bagian / Pekerjaan', 's' => 3], ['v' => 'Catatan', 's' => 3], ['v' => 'Pekerja', 's' => 3], ['v' => 'Durasi', 's' => 3], ['v' => 'Tarif', 's' => 3], ['v' => 'Subtotal', 's' => 3]];
    foreach ($labs as $l) {
        $rows[] = [
            ['v' => $l['role_name'], 's' => 4],
            ['v' => $l['notes'] ?: '-', 's' => 4],
            ['v' => (int)$l['worker_count'], 's' => 9, 't' => 'n'],
            ['v' => (float)$l['work_duration'], 's' => 9, 't' => 'n'],
            ['v' => (float)$l['rate'], 's' => 5, 't' => 'n'],
            ['v' => (float)$l['subtotal'], 's' => 5, 't' => 'n'],
        ];
    }
    $rows[] = [['v' => 'Total Biaya Tenaga Kerja Langsung', 's' => 6], ['v' => '', 's' => 6], ['v' => '', 's' => 6], ['v' => '', 's' => 6], ['v' => '', 's' => 6], ['v' => (float)$b['total_labor_cost'], 's' => 7, 't' => 'n']];

    $rows[] = [];
    $rows[] = [['v' => '3. BIAYA OVERHEAD PRODUKSI', 's' => 8]];
    $rows[] = [['v' => 'Komponen Overhead', 's' => 3], ['v' => 'Kategori', 's' => 3], ['v' => 'Catatan', 's' => 3], ['v' => '', 's' => 3], ['v' => '', 's' => 3], ['v' => 'Nominal', 's' => 3]];
    foreach ($ovhs as $o) {
        $rows[] = [
            ['v' => $o['overhead_name'], 's' => 4],
            ['v' => $o['category'], 's' => 4],
            ['v' => $o['notes'] ?: '-', 's' => 4],
            ['v' => '', 's' => 4],
            ['v' => '', 's' => 4],
            ['v' => (float)$o['amount'], 's' => 5, 't' => 'n'],
        ];
    }
    $rows[] = [['v' => 'Total Biaya Overhead Produksi', 's' => 6], ['v' => '', 's' => 6], ['v' => '', 's' => 6], ['v' => '', 's' => 6], ['v' => '', 's' => 6], ['v' => (float)$b['total_overhead_cost'], 's' => 7, 't' => 'n']];

    $rows[] = [];
    $rows[] = [['v' => 'TOTAL BIAYA PRODUKSI', 's' => 6], ['v' => '', 's' => 6], ['v' => '', 's' => 6], ['v' => '', 's' => 6], ['v' => '', 's' => 6], ['v' => (float)$b['total_production_cost'], 's' => 7, 't' => 'n']];
    $rows[] = [['v' => 'HPP PER UNIT (' . $b['product_unit'] . ')', 's' => 6], ['v' => '', 's' => 6], ['v' => '', 's' => 6], ['v' => '', 's' => 6], ['v' => '', 's' => 6], ['v' => (float)$b['hpp_per_unit'], 's' => 7, 't' => 'n']];

    send_spreadsheet($format, 'Laporan_Produksi_' . $b['batch_code'], 'Laporan Produksi', $rows);
}

// 7. Export Activity Log
if ($type === 'activity_logs') {
    $logs = $pdo->query('SELECT * FROM activity_logs ORDER BY created_at DESC, id DESC LIMIT 1000')->fetchAll();
    $rows = [
        [['v' => 'ACTIVITY LOG SISTEM - ' . strtoupper($settings['store_name']), 's' => 1]],
        [],
        [
            ['v' => 'Waktu', 's' => 3],
            ['v' => 'Pengguna', 's' => 3],
            ['v' => 'Role', 's' => 3],
            ['v' => 'Aksi', 's' => 3],
            ['v' => 'Modul', 's' => 3],
            ['v' => 'Deskripsi Aktivitas', 's' => 3],
            ['v' => 'IP Address', 's' => 3],
        ],
    ];
    foreach ($logs as $l) {
        $rows[] = [
            ['v' => $l['created_at'], 's' => 4],
            ['v' => $l['user_name'], 's' => 4],
            ['v' => strtoupper($l['user_role']), 's' => 4],
            ['v' => strtoupper($l['action_type']), 's' => 4],
            ['v' => $l['module'], 's' => 4],
            ['v' => $l['description'], 's' => 4],
            ['v' => $l['ip_address'] ?: '-', 's' => 4],
        ];
    }
    send_spreadsheet($format, 'Activity_Log_MIMORII_' . date('Ymd'), 'Activity Log', $rows);
}

set_flash('warning', 'Jenis export tidak dikenali.');
redirect(app_url('dashboard.php'));
