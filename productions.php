<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();
$pdo = db();
$pageTitle = 'Laporan Biaya Produksi';
$canEdit = has_role(['admin', 'staff']);

// Handle Soft Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'soft_delete') {
    verify_csrf();
    if (!$canEdit) {
        set_flash('danger', 'Anda tidak memiliki izin menghapus laporan produksi.');
        redirect(app_url('productions.php'));
    }
    $id = (int)($_POST['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT batch_code, approval_status FROM production_batches WHERE id = ? AND deleted_at IS NULL');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        if ($row['approval_status'] === 'Disetujui' && !has_role('admin')) {
            set_flash('warning', 'Laporan yang sudah Disetujui Owner hanya dapat dihapus oleh Admin.');
        } elseif (soft_delete_record($pdo, 'production_batches', $id, 'produksi', "laporan produksi {$row['batch_code']}")) {
            set_flash('success', "Laporan {$row['batch_code']} dipindahkan ke Riwayat Penghapusan.");
        }
    }
    redirect(app_url('productions.php'));
}

$search = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$productFilter = (int)($_GET['product_id'] ?? 0);

$sql = "
    SELECT pb.*, p.name AS product_name, p.code AS product_code, p.icon_emoji, p.unit AS product_unit, p.selling_price
    FROM production_batches pb
    JOIN products p ON p.id = pb.product_id
    WHERE pb.deleted_at IS NULL
";
$params = [];

if ($search !== '') {
    $sql .= ' AND (pb.batch_code LIKE ? OR pb.production_period LIKE ? OR p.name LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($statusFilter !== '') {
    $sql .= ' AND pb.approval_status = ?';
    $params[] = $statusFilter;
}
if ($productFilter > 0) {
    $sql .= ' AND pb.product_id = ?';
    $params[] = $productFilter;
}

$sql .= ' ORDER BY pb.production_date DESC, pb.id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$batches = $stmt->fetchAll();

$products = $pdo->query('SELECT id, name, icon_emoji FROM products WHERE deleted_at IS NULL ORDER BY name ASC')->fetchAll();

$sumTotal = 0;
foreach ($batches as $b) {
    $sumTotal += (float)$b['total_production_cost'];
}

include __DIR__ . '/includes/layout_header.php';
?>

<!-- Filter & Tombol Export -->
<div class="mmr-card p-3 p-md-4 mb-4">
  <div class="row g-3 align-items-center">
    <div class="col-xl-8">
      <form method="GET" class="row g-2">
        <div class="col-md-4">
          <div class="input-group">
            <span class="input-group-text bg-white text-primary"><i class="bi bi-search"></i></span>
            <input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Cari kode, periode, produk...">
          </div>
        </div>
        <div class="col-md-3">
          <select name="product_id" class="form-select" onchange="this.form.submit()">
            <option value="0">Semua Produk</option>
            <?php foreach ($products as $pr): ?>
              <option value="<?= (int)$pr['id'] ?>" <?= $productFilter === (int)$pr['id'] ? 'selected' : '' ?>><?= e($pr['icon_emoji'] . ' ' . $pr['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3">
          <select name="status" class="form-select" onchange="this.form.submit()">
            <option value="">Semua Status</option>
            <?php foreach (['Menunggu Persetujuan', 'Disetujui', 'Ditolak', 'Draft'] as $st): ?>
              <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2 d-grid">
          <button type="submit" class="btn btn-outline-primary">Filter</button>
        </div>
      </form>
    </div>

    <div class="col-xl-4 d-flex flex-wrap justify-content-xl-end gap-2">
      <div class="btn-group">
        <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown">
          <i class="bi bi-download me-1"></i>Export Rekap
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3">
          <li><a class="dropdown-item py-2" href="<?= e(app_url('export.php?type=productions&format=xlsx&status=' . urlencode($statusFilter) . '&product_id=' . $productFilter)) ?>"><i class="bi bi-file-earmark-excel text-success me-2"></i>Excel (.xlsx)</a></li>
          <li><a class="dropdown-item py-2" href="<?= e(app_url('export.php?type=productions&format=xls&status=' . urlencode($statusFilter) . '&product_id=' . $productFilter)) ?>"><i class="bi bi-file-earmark-spreadsheet text-success me-2"></i>Excel (.xls)</a></li>
          <li><a class="dropdown-item py-2" href="<?= e(app_url('export.php?type=productions&format=pdf&status=' . urlencode($statusFilter) . '&product_id=' . $productFilter)) ?>"><i class="bi bi-file-earmark-pdf text-danger me-2"></i>PDF (.pdf)</a></li>
        </ul>
      </div>

      <?php if ($canEdit): ?>
        <a href="<?= e(app_url('production_form.php')) ?>" class="btn btn-primary">
          <i class="bi bi-plus-circle me-1"></i>Hitung Baru
        </a>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Tabel Daftar Laporan Biaya Produksi -->
<div class="mmr-card">
  <div class="mmr-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="fw-bold text-primary">Total Ditemukan: <?= count($batches) ?> Laporan</div>
    <div class="fw-bold text-dark">Akumulasi Biaya: <span class="text-primary tabular-nums"><?= e(rupiah($sumTotal)) ?></span></div>
  </div>
  <div class="table-responsive">
    <table class="table mmr-table align-middle">
      <thead>
        <tr>
          <th>Kode &amp; Periode</th>
          <th>Produk</th>
          <th class="text-end">Qty</th>
          <th class="text-end">Bahan Baku</th>
          <th class="text-end">Tenaga Kerja</th>
          <th class="text-end">Overhead</th>
          <th class="text-end">Total Biaya</th>
          <th class="text-end">HPP / Unit</th>
          <th>Persetujuan Owner</th>
          <th class="text-end">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($batches)): ?>
          <tr>
            <td colspan="10" class="text-center py-5 text-secondary">Belum ada laporan produksi sesuai filter yang dipilih.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($batches as $b): ?>
            <tr>
              <td>
                <div class="fw-bold text-primary"><?= e($b['batch_code']) ?></div>
                <div class="small text-secondary"><?= e($b['production_period']) ?></div>
                <div class="small text-muted"><?= e(indo_date($b['production_date'])) ?></div>
              </td>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <span class="mmr-emoji-avatar"><?= e($b['icon_emoji']) ?></span>
                  <div>
                    <div class="fw-bold"><?= e($b['product_name']) ?></div>
                    <div class="small text-secondary"><?= e($b['product_code']) ?></div>
                  </div>
                </div>
              </td>
              <td class="text-end tabular-nums fw-semibold"><?= format_number($b['quantity_produced'], 0) ?> <span class="small text-muted"><?= e($b['product_unit']) ?></span></td>
              <td class="text-end tabular-nums"><?= e(rupiah($b['total_material_cost'])) ?></td>
              <td class="text-end tabular-nums"><?= e(rupiah($b['total_labor_cost'])) ?></td>
              <td class="text-end tabular-nums"><?= e(rupiah($b['total_overhead_cost'])) ?></td>
              <td class="text-end tabular-nums fw-bold"><?= e(rupiah($b['total_production_cost'])) ?></td>
              <td class="text-end tabular-nums fw-bold text-primary"><?= e(rupiah($b['hpp_per_unit'])) ?></td>
              <td>
                <div><?= status_badge($b['approval_status']) ?></div>
                <?php if (!empty($b['approved_by_name'])): ?>
                  <div class="small text-secondary mt-1"><?= e($b['approved_by_name']) ?></div>
                  <div class="small text-muted"><?= e(indo_date($b['approved_at'], true)) ?></div>
                <?php endif; ?>
              </td>
              <td class="text-end text-nowrap">
                <a href="<?= e(app_url('production_detail.php?id=' . (int)$b['id'])) ?>" class="btn btn-sm btn-primary" title="Buka Laporan Lengkap">
                  <i class="bi bi-file-earmark-text"></i>
                </a>
                <a href="<?= e(app_url('print_report.php?id=' . (int)$b['id'])) ?>" target="_blank" class="btn btn-sm btn-outline-primary" title="Cetak">
                  <i class="bi bi-printer"></i>
                </a>
                <?php if ($canEdit && ($b['approval_status'] !== 'Disetujui' || has_role('admin'))): ?>
                  <a href="<?= e(app_url('production_form.php?id=' . (int)$b['id'])) ?>" class="btn btn-sm btn-light border" title="Edit">
                    <i class="bi bi-pencil-square"></i>
                  </a>
                  <button type="button" class="btn btn-sm btn-outline-danger" title="Hapus"
                    data-bs-toggle="modal" data-bs-target="#confirmSoftDeleteModal"
                    data-id="<?= (int)$b['id'] ?>"
                    data-name="<?= e($b['batch_code'] . ' - ' . $b['product_name']) ?>">
                    <i class="bi bi-trash3"></i>
                  </button>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/layout_footer.php'; ?>
