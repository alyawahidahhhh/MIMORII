<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();
$pdo = db();
$settings = get_app_settings();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    set_flash('warning', 'ID laporan produksi tidak valid.');
    redirect(app_url('productions.php'));
}

// Handle Tindakan Persetujuan / Penolakan Owner langsung dari detail laporan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'approve_decision') {
    verify_csrf();
    if (!has_role(['owner', 'admin'])) {
        set_flash('danger', 'Hanya Owner atau Admin yang dapat menyetujui atau menolak laporan.');
        redirect(app_url('production_detail.php?id=' . $id));
    }

    $decision = ($_POST['decision'] ?? '') === 'Disetujui' ? 'Disetujui' : 'Ditolak';
    $approvalNotes = trim($_POST['approval_notes'] ?? '');
    if ($decision === 'Ditolak' && $approvalNotes === '') {
        set_flash('danger', 'Harap sertakan catatan alasan penolakan agar Staff dapat melakukan revisi.');
        redirect(app_url('production_detail.php?id=' . $id));
    }

    $user = current_user();
    $upd = $pdo->prepare(
        'UPDATE production_batches
         SET approval_status = ?, approved_by = ?, approved_by_name = ?, approved_at = NOW(), approval_notes = ?
         WHERE id = ? AND deleted_at IS NULL'
    );
    $upd->execute([$decision, $user['id'], $user['full_name'], $approvalNotes ?: 'Disetujui tanpa catatan tambahan.', $id]);

    $pdo->prepare(
        'INSERT INTO approval_histories (batch_id, status, acted_by, acted_by_name, acted_by_role, notes, acted_at)
         VALUES (?, ?, ?, ?, ?, ?, NOW())'
    )->execute([$id, $decision, $user['id'], $user['full_name'], $user['role'], $approvalNotes ?: 'Disetujui.']);

    $bCodeStmt = $pdo->prepare('SELECT batch_code FROM production_batches WHERE id = ?');
    $bCodeStmt->execute([$id]);
    $bCode = $bCodeStmt->fetchColumn() ?: ('#' . $id);

    log_activity($pdo, 'persetujuan', 'produksi', $id, "{$decision} laporan produksi {$bCode}. Catatan: " . ($approvalNotes ?: '-'));
    set_flash('success', "Laporan {$bCode} telah ditandai {$decision}.");
    redirect(app_url('production_detail.php?id=' . $id));
}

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
    set_flash('danger', 'Laporan biaya produksi tidak ditemukan.');
    redirect(app_url('productions.php'));
}

$mStmt = $pdo->prepare('SELECT * FROM production_materials WHERE batch_id = ? ORDER BY id ASC');
$mStmt->execute([$id]);
$materials = $mStmt->fetchAll();

$lStmt = $pdo->prepare('SELECT * FROM production_labor_costs WHERE batch_id = ? ORDER BY id ASC');
$lStmt->execute([$id]);
$labors = $lStmt->fetchAll();

$oStmt = $pdo->prepare('SELECT * FROM production_overhead_costs WHERE batch_id = ? ORDER BY id ASC');
$oStmt->execute([$id]);
$overheads = $oStmt->fetchAll();

$hStmt = $pdo->prepare('SELECT * FROM approval_histories WHERE batch_id = ? ORDER BY acted_at DESC, id DESC');
$hStmt->execute([$id]);
$histories = $hStmt->fetchAll();

$pageTitle = 'Laporan Produksi ' . $batch['batch_code'];
$sellPrice = (float)$batch['selling_price'];
$hppUnit = (float)$batch['hpp_per_unit'];
$profitPerUnit = $sellPrice - $hppUnit;
$marginPct = $sellPrice > 0 ? ($profitPerUnit / $sellPrice) * 100 : 0;

include __DIR__ . '/includes/layout_header.php';
?>

<!-- Toolbar Aksi Laporan -->
<div class="mmr-card p-3 p-md-4 mb-4 no-print">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div class="d-flex align-items-center gap-3">
      <div class="mmr-emoji-avatar lg"><?= e($batch['icon_emoji']) ?></div>
      <div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
          <h4 class="fw-bold text-primary mb-0"><?= e($batch['batch_code']) ?></h4>
          <?= status_badge($batch['approval_status']) ?>
        </div>
        <div class="text-secondary"><?= e($batch['product_name']) ?> &bull; <?= e($batch['production_period']) ?></div>
      </div>
    </div>

    <div class="d-flex flex-wrap gap-2">
      <a href="<?= e(app_url('productions.php')) ?>" class="btn btn-light border"><i class="bi bi-arrow-left me-1"></i>Daftar</a>
      <?php if (has_role(['admin', 'staff']) && ($batch['approval_status'] !== 'Disetujui' || has_role('admin'))): ?>
        <a href="<?= e(app_url('production_form.php?id=' . (int)$batch['id'])) ?>" class="btn btn-outline-primary">
          <i class="bi bi-pencil-square me-1"></i>Edit Data
        </a>
      <?php endif; ?>
      <a href="<?= e(app_url('print_report.php?id=' . (int)$batch['id'])) ?>" target="_blank" class="btn btn-outline-primary">
        <i class="bi bi-printer me-1"></i>Cetak Laporan
      </a>
      <div class="btn-group">
        <button type="button" class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown">
          <i class="bi bi-download me-1"></i>Unduh Laporan
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3">
          <li><a class="dropdown-item py-2" href="<?= e(app_url('export.php?type=production_detail&id=' . (int)$batch['id'] . '&format=pdf')) ?>"><i class="bi bi-file-earmark-pdf text-danger me-2"></i>Unduh PDF Resmi (.pdf)</a></li>
          <li><a class="dropdown-item py-2" href="<?= e(app_url('export.php?type=production_detail&id=' . (int)$batch['id'] . '&format=xlsx')) ?>"><i class="bi bi-file-earmark-excel text-success me-2"></i>Unduh Excel (.xlsx)</a></li>
          <li><a class="dropdown-item py-2" href="<?= e(app_url('export.php?type=production_detail&id=' . (int)$batch['id'] . '&format=xls')) ?>"><i class="bi bi-file-earmark-spreadsheet text-success me-2"></i>Unduh Excel (.xls)</a></li>
        </ul>
      </div>
    </div>
  </div>
</div>

<!-- Panel Persetujuan Khusus Owner / Admin -->
<?php if (has_role(['owner', 'admin'])): ?>
<div class="mmr-card p-4 mb-4 border-primary no-print" style="border-width: 1.5px !important; background: #f8fbff;">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
      <h5 class="fw-bold text-primary mb-0">👑 Panel Persetujuan Owner MIMORII</h5>
      <div class="small text-secondary">Periksa rincian biaya produksi di bawah lalu berikan keputusan persetujuan atau penolakan.</div>
    </div>
    <div><?= status_badge($batch['approval_status']) ?></div>
  </div>

  <form method="POST" class="row g-3 align-items-end">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="approve_decision">
    <div class="col-lg-7">
      <label class="form-label">Catatan Persetujuan / Penolakan Owner</label>
      <input type="text" name="approval_notes" class="form-control" value="<?= e($batch['approval_notes'] ?? '') ?>" placeholder="Tuliskan catatan evaluasi, persetujuan, atau alasan penolakan...">
    </div>
    <div class="col-lg-5 d-flex flex-wrap gap-2 justify-content-lg-end">
      <button type="submit" name="decision" value="Disetujui" class="btn btn-success px-4 py-2 fw-bold">
        <i class="bi bi-check-circle me-1"></i>Setujui Laporan
      </button>
      <button type="submit" name="decision" value="Ditolak" class="btn btn-danger px-4 py-2 fw-bold">
        <i class="bi bi-x-circle me-1"></i>Tolak Laporan
      </button>
    </div>
  </form>
</div>
<?php endif; ?>

<!-- Dokumen Laporan Biaya Produksi Resmi -->
<div class="mmr-card p-4 p-md-5 mb-4">
  <!-- Kop Laporan -->
  <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 pb-4 mb-4 border-bottom border-primary-subtle">
    <div>
      <div class="d-flex align-items-center gap-3 mb-2">
        <div class="mmr-emoji-avatar lg">🍪</div>
        <div>
          <h3 class="fw-800 text-primary mb-0">LAPORAN BIAYA PRODUKSI <?= e(strtoupper(APP_NAME)) ?></h3>
          <div class="text-secondary"><?= e($settings['store_name']) ?> &bull; <?= e($settings['store_address']) ?></div>
        </div>
      </div>
    </div>
    <div class="text-md-end">
      <div class="small text-secondary">Kode Produksi</div>
      <div class="fs-5 fw-bold text-primary"><?= e($batch['batch_code']) ?></div>
      <div class="small text-secondary mt-1">Dibuat oleh: <strong><?= e($batch['created_by_name'] ?: '-') ?></strong></div>
    </div>
  </div>

  <!-- Identitas Produk & Ringkasan KPI -->
  <div class="row g-3 mb-4">
    <div class="col-md-6">
      <div class="p-3 bg-light rounded-3 border h-100">
        <div class="small fw-bold text-primary text-uppercase mb-2">Identitas Produk &amp; Produksi</div>
        <table class="table table-sm table-borderless mb-0">
          <tr><td class="text-secondary" style="width:160px;">Produk Cemilan</td><td class="fw-bold"><?= e($batch['icon_emoji'] . ' ' . $batch['product_name']) ?> (<?= e($batch['product_code']) ?>)</td></tr>
          <tr><td class="text-secondary">Kategori</td><td><?= e($batch['product_category']) ?></td></tr>
          <tr><td class="text-secondary">Periode Produksi</td><td class="fw-semibold"><?= e($batch['production_period']) ?></td></tr>
          <tr><td class="text-secondary">Tanggal Produksi</td><td><?= e(indo_date($batch['production_date'])) ?></td></tr>
          <tr><td class="text-secondary">Jumlah Dihasilkan</td><td class="fw-bold text-primary"><?= format_number($batch['quantity_produced'], 0) ?> <?= e($batch['product_unit']) ?></td></tr>
        </table>
      </div>
    </div>
    <div class="col-md-6">
      <div class="p-3 bg-light rounded-3 border h-100">
        <div class="small fw-bold text-primary text-uppercase mb-2">Ringkasan Biaya &amp; Persetujuan</div>
        <table class="table table-sm table-borderless mb-0">
          <tr><td class="text-secondary" style="width:185px;">Total Biaya Produksi</td><td class="fw-bold fs-5 text-dark tabular-nums"><?= e(rupiah($batch['total_production_cost'])) ?></td></tr>
          <tr><td class="text-secondary">HPP per Unit</td><td class="fw-bold fs-5 text-primary tabular-nums"><?= e(rupiah($hppUnit)) ?> / <?= e($batch['product_unit']) ?></td></tr>
          <tr><td class="text-secondary">Harga Jual Standar</td><td class="tabular-nums"><?= e(rupiah($sellPrice)) ?> (Margin <?= number_format($marginPct, 1, ',', '.') ?>%)</td></tr>
          <tr><td class="text-secondary">Status Persetujuan</td><td><?= status_badge($batch['approval_status']) ?></td></tr>
          <tr><td class="text-secondary">Disetujui / Diperiksa</td><td><?= e($batch['approved_by_name'] ?: '-') ?> <?= $batch['approved_at'] ? '(' . e(indo_date($batch['approved_at'], true)) . ')' : '' ?></td></tr>
        </table>
      </div>
    </div>
  </div>

  <!-- 1. Tabel Bahan Baku -->
  <h6 class="fw-bold text-primary mb-2">1. Rincian Penggunaan Bahan Baku Langsung</h6>
  <div class="table-responsive mb-4">
    <table class="table mmr-table table-bordered align-middle">
      <thead>
        <tr>
          <th style="width:50px;">No</th>
          <th>Kode</th>
          <th>Nama Bahan Baku</th>
          <th class="text-end">Jumlah Pakai</th>
          <th class="text-end">Harga Satuan</th>
          <th class="text-end">Subtotal</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($materials as $idx => $m): ?>
          <tr>
            <td><?= $idx + 1 ?></td>
            <td><span class="badge bg-light text-dark border"><?= e($m['material_code']) ?></span></td>
            <td><span class="me-2"><?= e($m['material_emoji']) ?></span><strong><?= e($m['material_name']) ?></strong></td>
            <td class="text-end tabular-nums"><?= format_number($m['qty_used'], 3) ?> <?= e($m['unit']) ?></td>
            <td class="text-end tabular-nums"><?= e(rupiah($m['unit_price'])) ?></td>
            <td class="text-end tabular-nums fw-bold"><?= e(rupiah($m['subtotal'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr class="table-primary">
          <th colspan="5" class="text-end">Total Biaya Bahan Baku Langsung</th>
          <th class="text-end tabular-nums fs-6"><?= e(rupiah($batch['total_material_cost'])) ?></th>
        </tr>
      </tfoot>
    </table>
  </div>

  <!-- 2. Tabel Tenaga Kerja Langsung -->
  <h6 class="fw-bold text-primary mb-2">2. Biaya Tenaga Kerja Langsung</h6>
  <div class="table-responsive mb-4">
    <table class="table mmr-table table-bordered align-middle">
      <thead>
        <tr>
          <th style="width:50px;">No</th>
          <th>Bagian / Pekerjaan</th>
          <th class="text-end">Jumlah Pekerja</th>
          <th class="text-end">Durasi Kerja</th>
          <th class="text-end">Tarif Upah</th>
          <th class="text-end">Subtotal</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($labors)): ?>
          <tr><td colspan="6" class="text-center text-secondary">Tidak ada biaya tenaga kerja langsung.</td></tr>
        <?php else: ?>
          <?php foreach ($labors as $idx => $l): ?>
            <tr>
              <td><?= $idx + 1 ?></td>
              <td>
                <strong><?= e($l['role_name']) ?></strong>
                <?php if (!empty($l['notes'])): ?><div class="small text-secondary"><?= e($l['notes']) ?></div><?php endif; ?>
              </td>
              <td class="text-end tabular-nums"><?= (int)$l['worker_count'] ?> orang</td>
              <td class="text-end tabular-nums"><?= format_number($l['work_duration']) ?> <?= e($l['duration_unit']) ?></td>
              <td class="text-end tabular-nums"><?= e(rupiah($l['rate'])) ?></td>
              <td class="text-end tabular-nums fw-bold"><?= e(rupiah($l['subtotal'])) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr class="table-primary">
          <th colspan="5" class="text-end">Total Biaya Tenaga Kerja Langsung</th>
          <th class="text-end tabular-nums fs-6"><?= e(rupiah($batch['total_labor_cost'])) ?></th>
        </tr>
      </tfoot>
    </table>
  </div>

  <!-- 3. Tabel Overhead Pabrik -->
  <h6 class="fw-bold text-primary mb-2">3. Biaya Overhead Produksi (Pabrik)</h6>
  <div class="table-responsive mb-4">
    <table class="table mmr-table table-bordered align-middle">
      <thead>
        <tr>
          <th style="width:50px;">No</th>
          <th>Nama Komponen Overhead</th>
          <th>Kategori</th>
          <th>Catatan</th>
          <th class="text-end">Nominal Biaya</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($overheads)): ?>
          <tr><td colspan="5" class="text-center text-secondary">Tidak ada biaya overhead pabrik.</td></tr>
        <?php else: ?>
          <?php foreach ($overheads as $idx => $o): ?>
            <tr>
              <td><?= $idx + 1 ?></td>
              <td><strong><?= e($o['overhead_name']) ?></strong></td>
              <td><span class="badge bg-light text-dark border"><?= e($o['category']) ?></span></td>
              <td class="text-secondary"><?= e($o['notes'] ?: '-') ?></td>
              <td class="text-end tabular-nums fw-bold"><?= e(rupiah($o['amount'])) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr class="table-primary">
          <th colspan="4" class="text-end">Total Biaya Overhead Produksi</th>
          <th class="text-end tabular-nums fs-6"><?= e(rupiah($batch['total_overhead_cost'])) ?></th>
        </tr>
      </tfoot>
    </table>
  </div>

  <!-- Rekapitulasi Akhir & Tanda Tangan / Persetujuan Owner -->
  <div class="row g-4 mt-2">
    <div class="col-md-6">
      <div class="p-4 rounded-4 border bg-light h-100">
        <div class="fw-bold text-primary mb-2">Catatan Produksi &amp; Persetujuan</div>
        <p class="mb-2"><strong>Catatan Produksi:</strong> <?= e($batch['notes'] ?: '-') ?></p>
        <p class="mb-0"><strong>Catatan Owner:</strong> <?= e($batch['approval_notes'] ?: '-') ?></p>
      </div>
    </div>
    <div class="col-md-6">
      <div class="p-4 rounded-4 border border-primary bg-primary-subtle h-100">
        <div class="d-flex justify-content-between mb-2">
          <span>Total Bahan Baku</span><strong class="tabular-nums"><?= e(rupiah($batch['total_material_cost'])) ?></strong>
        </div>
        <div class="d-flex justify-content-between mb-2">
          <span>Total Tenaga Kerja</span><strong class="tabular-nums"><?= e(rupiah($batch['total_labor_cost'])) ?></strong>
        </div>
        <div class="d-flex justify-content-between mb-2 pb-2 border-bottom border-primary-subtle">
          <span>Total Overhead</span><strong class="tabular-nums"><?= e(rupiah($batch['total_overhead_cost'])) ?></strong>
        </div>
        <div class="d-flex justify-content-between mb-2 fs-5 fw-bold text-dark">
          <span>Total Biaya Produksi</span><span class="tabular-nums"><?= e(rupiah($batch['total_production_cost'])) ?></span>
        </div>
        <div class="d-flex justify-content-between fs-4 fw-800 text-primary">
          <span>HPP per Unit</span><span class="tabular-nums"><?= e(rupiah($hppUnit)) ?></span>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Riwayat Persetujuan -->
<div class="mmr-card no-print">
  <div class="mmr-card-header">
    <h5 class="fw-bold text-primary mb-0"><i class="bi bi-clock-history me-2"></i>Riwayat Pengajuan &amp; Persetujuan</h5>
  </div>
  <div class="table-responsive">
    <table class="table mmr-table align-middle">
      <thead>
        <tr>
          <th>Tanggal &amp; Jam</th>
          <th>Status</th>
          <th>Oleh</th>
          <th>Catatan</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($histories)): ?>
          <tr><td colspan="4" class="text-center py-4 text-secondary">Belum ada riwayat persetujuan.</td></tr>
        <?php else: ?>
          <?php foreach ($histories as $h): ?>
            <tr>
              <td class="text-nowrap"><?= e(indo_date($h['acted_at'], true)) ?></td>
              <td><?= status_badge($h['status']) ?></td>
              <td><strong><?= e($h['acted_by_name']) ?></strong> <span class="ms-1"><?= role_badge($h['acted_by_role']) ?></span></td>
              <td><?= e($h['notes'] ?: '-') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/layout_footer.php'; ?>
