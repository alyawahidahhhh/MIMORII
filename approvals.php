<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_role(['owner', 'admin']);
$pdo = db();
$pageTitle = 'Persetujuan Laporan Owner';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $batchId = (int)($_POST['batch_id'] ?? 0);
    $decision = ($_POST['decision'] ?? '') === 'Disetujui' ? 'Disetujui' : 'Ditolak';
    $notes = trim($_POST['approval_notes'] ?? '');

    if ($batchId <= 0) {
        set_flash('danger', 'Data laporan tidak valid.');
        redirect(app_url('approvals.php'));
    }
    if ($decision === 'Ditolak' && $notes === '') {
        set_flash('danger', 'Mohon isi catatan penolakan agar Staff mengetahui bagian yang perlu diperbaiki.');
        redirect(app_url('approvals.php'));
    }

    $chk = $pdo->prepare('SELECT batch_code FROM production_batches WHERE id = ? AND deleted_at IS NULL');
    $chk->execute([$batchId]);
    $batchCode = $chk->fetchColumn();
    if (!$batchCode) {
        set_flash('danger', 'Laporan produksi tidak ditemukan.');
        redirect(app_url('approvals.php'));
    }

    $user = current_user();
    $upd = $pdo->prepare(
        'UPDATE production_batches
         SET approval_status = ?, approved_by = ?, approved_by_name = ?, approved_at = NOW(), approval_notes = ?
         WHERE id = ?'
    );
    $upd->execute([$decision, $user['id'], $user['full_name'], $notes ?: 'Disetujui oleh Owner.', $batchId]);

    $pdo->prepare(
        'INSERT INTO approval_histories (batch_id, status, acted_by, acted_by_name, acted_by_role, notes, acted_at)
         VALUES (?, ?, ?, ?, ?, ?, NOW())'
    )->execute([$batchId, $decision, $user['id'], $user['full_name'], $user['role'], $notes ?: 'Disetujui oleh Owner.']);

    log_activity($pdo, 'persetujuan', 'produksi', $batchId, "{$decision} laporan produksi {$batchCode} melalui menu Persetujuan Owner. Catatan: " . ($notes ?: '-'));
    set_flash('success', "Laporan {$batchCode} berhasil diubah statusnya menjadi {$decision}.");
    redirect(app_url('approvals.php'));
}

$tab = $_GET['tab'] ?? 'pending';
$validTabs = ['pending', 'approved', 'rejected', 'all'];
if (!in_array($tab, $validTabs, true)) {
    $tab = 'pending';
}

$counts = $pdo->query("
    SELECT
      SUM(CASE WHEN approval_status = 'Menunggu Persetujuan' THEN 1 ELSE 0 END) AS pending_cnt,
      SUM(CASE WHEN approval_status = 'Disetujui' THEN 1 ELSE 0 END) AS approved_cnt,
      SUM(CASE WHEN approval_status = 'Ditolak' THEN 1 ELSE 0 END) AS rejected_cnt,
      COUNT(*) AS all_cnt
    FROM production_batches
    WHERE deleted_at IS NULL
")->fetch();

$whereStatus = '';
if ($tab === 'pending') $whereStatus = " AND pb.approval_status = 'Menunggu Persetujuan'";
elseif ($tab === 'approved') $whereStatus = " AND pb.approval_status = 'Disetujui'";
elseif ($tab === 'rejected') $whereStatus = " AND pb.approval_status = 'Ditolak'";

$batches = $pdo->query("
    SELECT pb.*, p.name AS product_name, p.code AS product_code, p.unit AS product_unit, p.icon_emoji, p.selling_price
    FROM production_batches pb
    JOIN products p ON p.id = pb.product_id
    WHERE pb.deleted_at IS NULL {$whereStatus}
    ORDER BY pb.production_date DESC, pb.id DESC
")->fetchAll();

include __DIR__ . '/includes/layout_header.php';
?>

<!-- Tab Filter Status Persetujuan -->
<div class="mmr-card p-3 mb-4">
  <ul class="nav nav-pills gap-2">
    <li class="nav-item">
      <a class="nav-link <?= $tab === 'pending' ? 'active' : '' ?>" href="<?= e(app_url('approvals.php?tab=pending')) ?>">
        ⏳ Menunggu Persetujuan <span class="badge bg-warning text-dark ms-1"><?= (int)$counts['pending_cnt'] ?></span>
      </a>
    </li>
    <li class="nav-item">
      <a class="nav-link <?= $tab === 'approved' ? 'active' : '' ?>" href="<?= e(app_url('approvals.php?tab=approved')) ?>">
        ✅ Disetujui <span class="badge bg-success-subtle text-success ms-1"><?= (int)$counts['approved_cnt'] ?></span>
      </a>
    </li>
    <li class="nav-item">
      <a class="nav-link <?= $tab === 'rejected' ? 'active' : '' ?>" href="<?= e(app_url('approvals.php?tab=rejected')) ?>">
        ❌ Ditolak <span class="badge bg-danger-subtle text-danger ms-1"><?= (int)$counts['rejected_cnt'] ?></span>
      </a>
    </li>
    <li class="nav-item">
      <a class="nav-link <?= $tab === 'all' ? 'active' : '' ?>" href="<?= e(app_url('approvals.php?tab=all')) ?>">
        📋 Semua Laporan <span class="badge bg-secondary-subtle text-secondary ms-1"><?= (int)$counts['all_cnt'] ?></span>
      </a>
    </li>
  </ul>
</div>

<?php if (empty($batches)): ?>
  <div class="mmr-card p-5 text-center text-secondary">
    <div style="font-size:3rem;">✅</div>
    <h5 class="fw-bold text-dark mt-2">Tidak Ada Laporan Pada Kategori Ini</h5>
    <p class="mb-0">Semua pengajuan laporan biaya produksi pada tab ini sudah ditindaklanjuti.</p>
  </div>
<?php else: ?>
  <div class="d-grid gap-4">
    <?php foreach ($batches as $b): ?>
      <div class="mmr-card p-4">
        <div class="row g-4 align-items-center">
          <div class="col-lg-7">
            <div class="d-flex align-items-start gap-3 mb-3">
              <div class="mmr-emoji-avatar lg"><?= e($b['icon_emoji']) ?></div>
              <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                  <h5 class="fw-bold text-primary mb-0"><?= e($b['batch_code']) ?></h5>
                  <?= status_badge($b['approval_status']) ?>
                </div>
                <div class="fw-bold fs-5 text-dark mt-1"><?= e($b['product_name']) ?></div>
                <div class="small text-secondary">
                  Periode: <strong><?= e($b['production_period']) ?></strong> &bull;
                  Tanggal: <?= e(indo_date($b['production_date'])) ?> &bull;
                  Diajukan oleh: <strong><?= e($b['created_by_name'] ?: '-') ?></strong>
                </div>
              </div>
            </div>

            <div class="row g-2 text-center">
              <div class="col-6 col-sm-3">
                <div class="p-2 rounded-3 bg-light border">
                  <div class="small text-secondary">Bahan Baku</div>
                  <div class="fw-bold tabular-nums"><?= e(rupiah($b['total_material_cost'])) ?></div>
                </div>
              </div>
              <div class="col-6 col-sm-3">
                <div class="p-2 rounded-3 bg-light border">
                  <div class="small text-secondary">Tenaga Kerja</div>
                  <div class="fw-bold tabular-nums"><?= e(rupiah($b['total_labor_cost'])) ?></div>
                </div>
              </div>
              <div class="col-6 col-sm-3">
                <div class="p-2 rounded-3 bg-light border">
                  <div class="small text-secondary">Overhead</div>
                  <div class="fw-bold tabular-nums"><?= e(rupiah($b['total_overhead_cost'])) ?></div>
                </div>
              </div>
              <div class="col-6 col-sm-3">
                <div class="p-2 rounded-3 bg-primary-subtle border border-primary-subtle">
                  <div class="small text-primary fw-semibold">HPP / <?= e($b['product_unit']) ?></div>
                  <div class="fw-800 text-primary tabular-nums"><?= e(rupiah($b['hpp_per_unit'])) ?></div>
                </div>
              </div>
            </div>

            <?php if (!empty($b['approved_by_name'])): ?>
              <div class="mt-3 p-3 rounded-3 bg-light border small">
                <strong>Catatan Sebelumnya (<?= e($b['approved_by_name']) ?> &bull; <?= e(indo_date($b['approved_at'], true)) ?>):</strong>
                <div class="text-dark mt-1"><?= e($b['approval_notes'] ?: '-') ?></div>
              </div>
            <?php endif; ?>
          </div>

          <div class="col-lg-5 border-start-lg">
            <form method="POST" class="d-grid gap-2">
              <?= csrf_field() ?>
              <input type="hidden" name="batch_id" value="<?= (int)$b['id'] ?>">
              <label class="form-label small mb-0">Catatan Owner (Wajib jika menolak)</label>
              <textarea name="approval_notes" class="form-control" rows="2" placeholder="Contoh: Perhitungan sudah sesuai dan efisien..."><?= e($b['approval_notes'] ?? '') ?></textarea>
              <div class="d-flex flex-wrap gap-2 mt-1">
                <button type="submit" name="decision" value="Disetujui" class="btn btn-success flex-grow-1 fw-bold">
                  <i class="bi bi-check-circle me-1"></i>Setujui
                </button>
                <button type="submit" name="decision" value="Ditolak" class="btn btn-danger flex-grow-1 fw-bold">
                  <i class="bi bi-x-circle me-1"></i>Tolak
                </button>
                <a href="<?= e(app_url('production_detail.php?id=' . (int)$b['id'])) ?>" class="btn btn-outline-primary">
                  <i class="bi bi-eye me-1"></i>Periksa Rincian
                </a>
              </div>
            </form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/layout_footer.php'; ?>
