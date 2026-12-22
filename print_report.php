<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();
$pdo = db();
$settings = get_app_settings();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("
    SELECT pb.*, p.name AS product_name, p.code AS product_code, p.category AS product_category,
           p.unit AS product_unit, p.selling_price, p.icon_emoji
    FROM production_batches pb
    JOIN products p ON p.id = pb.product_id
    WHERE pb.id = ? AND pb.deleted_at IS NULL
    LIMIT 1
");
$stmt->execute([$id]);
$batch = $stmt->fetch();

if (!$batch) {
    set_flash('danger', 'Laporan produksi tidak ditemukan.');
    redirect(app_url('productions.php'));
}

$materials = $pdo->prepare('SELECT * FROM production_materials WHERE batch_id = ? ORDER BY id ASC');
$materials->execute([$id]);
$materials = $materials->fetchAll();

$labors = $pdo->prepare('SELECT * FROM production_labor_costs WHERE batch_id = ? ORDER BY id ASC');
$labors->execute([$id]);
$labors = $labors->fetchAll();

$overheads = $pdo->prepare('SELECT * FROM production_overhead_costs WHERE batch_id = ? ORDER BY id ASC');
$overheads->execute([$id]);
$overheads = $overheads->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Cetak Laporan <?= e($batch['batch_code']) ?> - <?= e($settings['store_name']) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { font-family: 'Segoe UI', Arial, sans-serif; color: #0f172a; background: #eff6ff; padding: 24px; }
    .print-sheet { max-width: 900px; margin: 0 auto; background: #fff; padding: 36px 40px; border-radius: 12px; box-shadow: 0 10px 30px rgba(30,58,138,.08); }
    .kop-bar { background: linear-gradient(135deg, #1d4ed8, #2563eb); color: #fff; padding: 20px 24px; border-radius: 10px; margin-bottom: 22px; }
    .sec-title { background: #eff6ff; border-left: 4px solid #1d4ed8; color: #1e3a8a; font-weight: 700; padding: 7px 12px; margin: 18px 0 10px; }
    .table th { background: #1d4ed8 !important; color: #fff !important; font-size: 0.88rem; }
    @media print {
      body { background: #fff; padding: 0; }
      .print-sheet { box-shadow: none; padding: 0; max-width: 100%; }
      .no-print { display: none !important; }
      .kop-bar { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
      .table th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
  </style>
</head>
<body>
  <div class="no-print text-center mb-3">
    <button onclick="window.print()" class="btn btn-primary px-4 fw-bold">🖨️ Cetak Sekarang / Simpan PDF Browser</button>
    <a href="<?= e(app_url('export.php?type=production_detail&id=' . (int)$batch['id'] . '&format=pdf')) ?>" class="btn btn-outline-danger ms-2">📄 Unduh File PDF</a>
    <button onclick="window.close()" class="btn btn-light border ms-2">Tutup</button>
  </div>

  <div class="print-sheet">
    <div class="kop-bar d-flex justify-content-between align-items-center">
      <div>
        <h3 class="fw-bold mb-1">🍪 LAPORAN BIAYA PRODUKSI <?= e(strtoupper(APP_NAME)) ?></h3>
        <div class="small opacity-75"><?= e($settings['store_name']) ?> &bull; <?= e($settings['store_address']) ?> &bull; <?= e($settings['store_phone']) ?></div>
      </div>
      <div class="text-end">
        <div class="small opacity-75">Kode Batch</div>
        <div class="fs-5 fw-bold"><?= e($batch['batch_code']) ?></div>
      </div>
    </div>

    <div class="row g-3 mb-3 small">
      <div class="col-6">
        <table class="table table-sm table-bordered mb-0">
          <tr><th style="width:42%;background:#eff6ff !important;color:#1e3a8a !important;">Produk Cemilan</th><td><strong><?= e($batch['icon_emoji'] . ' ' . $batch['product_name']) ?></strong> (<?= e($batch['product_code']) ?>)</td></tr>
          <tr><th style="background:#eff6ff !important;color:#1e3a8a !important;">Periode Produksi</th><td><?= e($batch['production_period']) ?></td></tr>
          <tr><th style="background:#eff6ff !important;color:#1e3a8a !important;">Tanggal Produksi</th><td><?= e(indo_date($batch['production_date'])) ?></td></tr>
          <tr><th style="background:#eff6ff !important;color:#1e3a8a !important;">Jumlah Dihasilkan</th><td><strong><?= format_number($batch['quantity_produced'], 0) ?> <?= e($batch['product_unit']) ?></strong></td></tr>
        </table>
      </div>
      <div class="col-6">
        <table class="table table-sm table-bordered mb-0">
          <tr><th style="width:45%;background:#eff6ff !important;color:#1e3a8a !important;">Total Biaya Produksi</th><td><strong><?= e(rupiah($batch['total_production_cost'])) ?></strong></td></tr>
          <tr><th style="background:#eff6ff !important;color:#1e3a8a !important;">HPP per Unit</th><td><strong class="text-primary"><?= e(rupiah($batch['hpp_per_unit'])) ?></strong></td></tr>
          <tr><th style="background:#eff6ff !important;color:#1e3a8a !important;">Status Persetujuan</th><td><strong><?= e($batch['approval_status']) ?></strong></td></tr>
          <tr><th style="background:#eff6ff !important;color:#1e3a8a !important;">Disusun Oleh</th><td><?= e($batch['created_by_name'] ?: '-') ?></td></tr>
        </table>
      </div>
    </div>

    <div class="sec-title">1. Rincian Penggunaan Bahan Baku Langsung</div>
    <table class="table table-sm table-bordered">
      <thead>
        <tr><th>No</th><th>Kode</th><th>Nama Bahan Baku</th><th class="text-end">Jumlah</th><th class="text-end">Harga Satuan</th><th class="text-end">Subtotal</th></tr>
      </thead>
      <tbody>
        <?php foreach ($materials as $i => $m): ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td><?= e($m['material_code']) ?></td>
            <td><?= e($m['material_emoji'] . ' ' . $m['material_name']) ?></td>
            <td class="text-end"><?= format_number($m['qty_used'], 3) ?> <?= e($m['unit']) ?></td>
            <td class="text-end"><?= e(rupiah($m['unit_price'])) ?></td>
            <td class="text-end fw-bold"><?= e(rupiah($m['subtotal'])) ?></td>
          </tr>
        <?php endforeach; ?>
        <tr class="table-primary fw-bold"><td colspan="5" class="text-end">Total Biaya Bahan Baku Langsung</td><td class="text-end"><?= e(rupiah($batch['total_material_cost'])) ?></td></tr>
      </tbody>
    </table>

    <div class="sec-title">2. Biaya Tenaga Kerja Langsung</div>
    <table class="table table-sm table-bordered">
      <thead>
        <tr><th>No</th><th>Bagian / Pekerjaan</th><th class="text-end">Pekerja</th><th class="text-end">Durasi</th><th class="text-end">Tarif</th><th class="text-end">Subtotal</th></tr>
      </thead>
      <tbody>
        <?php foreach ($labors as $i => $l): ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td><?= e($l['role_name']) ?></td>
            <td class="text-end"><?= (int)$l['worker_count'] ?> orang</td>
            <td class="text-end"><?= format_number($l['work_duration']) ?> <?= e($l['duration_unit']) ?></td>
            <td class="text-end"><?= e(rupiah($l['rate'])) ?></td>
            <td class="text-end fw-bold"><?= e(rupiah($l['subtotal'])) ?></td>
          </tr>
        <?php endforeach; ?>
        <tr class="table-primary fw-bold"><td colspan="5" class="text-end">Total Biaya Tenaga Kerja Langsung</td><td class="text-end"><?= e(rupiah($batch['total_labor_cost'])) ?></td></tr>
      </tbody>
    </table>

    <div class="sec-title">3. Biaya Overhead Produksi</div>
    <table class="table table-sm table-bordered">
      <thead>
        <tr><th>No</th><th>Komponen Overhead</th><th>Kategori</th><th>Catatan</th><th class="text-end">Nominal</th></tr>
      </thead>
      <tbody>
        <?php foreach ($overheads as $i => $o): ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td><?= e($o['overhead_name']) ?></td>
            <td><?= e($o['category']) ?></td>
            <td><?= e($o['notes'] ?: '-') ?></td>
            <td class="text-end fw-bold"><?= e(rupiah($o['amount'])) ?></td>
          </tr>
        <?php endforeach; ?>
        <tr class="table-primary fw-bold"><td colspan="4" class="text-end">Total Biaya Overhead Produksi</td><td class="text-end"><?= e(rupiah($batch['total_overhead_cost'])) ?></td></tr>
      </tbody>
    </table>

    <div class="row mt-4 pt-3 border-top">
      <div class="col-7 small">
        <div class="fw-bold text-primary mb-1">Status &amp; Pengesahan Owner:</div>
        <div>Status: <strong><?= e($batch['approval_status']) ?></strong></div>
        <div>Pihak Penyetuju: <strong><?= e($batch['approved_by_name'] ?: '-') ?></strong></div>
        <div>Tanggal &amp; Jam: <?= e($batch['approved_at'] ? indo_date($batch['approved_at'], true) : '-') ?></div>
        <div>Catatan Owner: <?= e($batch['approval_notes'] ?: '-') ?></div>
      </div>
      <div class="col-5 text-center small">
        <div>Bandung, <?= e(indo_date(date('Y-m-d'))) ?></div>
        <div class="fw-bold mt-1"><?= e($settings['owner_title'] ?? 'Owner MIMORII') ?></div>
        <div style="height: 54px;"></div>
        <div class="fw-bold text-decoration-underline"><?= e($batch['approved_by_name'] ?: '( ____________________ )') ?></div>
      </div>
    </div>

    <div class="mt-4 pt-2 border-top text-center text-muted" style="font-size: 0.78rem;">
      <?= e($settings['report_footer_note'] ?? '') ?>
    </div>
  </div>
</body>
</html>
