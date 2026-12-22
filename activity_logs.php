<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();
$pdo = db();
$pageTitle = 'Activity Log Sistem';

$actionFilter = trim($_GET['action_type'] ?? '');
$moduleFilter = trim($_GET['module'] ?? '');
$search = trim($_GET['q'] ?? '');

$sql = 'SELECT * FROM activity_logs WHERE 1=1';
$params = [];

if ($actionFilter !== '') {
    $sql .= ' AND action_type = ?';
    $params[] = $actionFilter;
}
if ($moduleFilter !== '') {
    $sql .= ' AND module = ?';
    $params[] = $moduleFilter;
}
if ($search !== '') {
    $sql .= ' AND (user_name LIKE ? OR description LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
}
$sql .= ' ORDER BY created_at DESC, id DESC LIMIT 300';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

function action_badge($action)
{
    switch ($action) {
        case 'tambah':
            return '<span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">➕ Tambah</span>';
        case 'edit':
            return '<span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">✏️ Edit</span>';
        case 'hapus':
        case 'hapus_permanen':
            return '<span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">🗑️ Hapus</span>';
        case 'restore':
            return '<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle px-2 py-1">♻️ Restore</span>';
        case 'persetujuan':
            return '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">✅ Persetujuan</span>';
        default:
            return '<span class="badge bg-light text-dark border px-2 py-1">' . e(strtoupper($action)) . '</span>';
    }
}

include __DIR__ . '/includes/layout_header.php';
?>

<div class="mmr-card p-3 p-md-4 mb-4">
  <div class="row g-3 align-items-center">
    <div class="col-lg-9">
      <form method="GET" class="row g-2">
        <div class="col-md-4">
          <input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Cari nama pengguna atau aktivitas...">
        </div>
        <div class="col-md-3">
          <select name="action_type" class="form-select" onchange="this.form.submit()">
            <option value="">Semua Jenis Aksi</option>
            <?php foreach (['tambah', 'edit', 'hapus', 'restore', 'persetujuan', 'login', 'logout'] as $act): ?>
              <option value="<?= e($act) ?>" <?= $actionFilter === $act ? 'selected' : '' ?>><?= e(ucfirst($act)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3">
          <select name="module" class="form-select" onchange="this.form.submit()">
            <option value="">Semua Modul</option>
            <?php foreach (['bahan_baku', 'produk', 'produksi', 'pengguna', 'pengaturan', 'autentikasi'] as $mod): ?>
              <option value="<?= e($mod) ?>" <?= $moduleFilter === $mod ? 'selected' : '' ?>><?= e(str_replace('_', ' ', ucfirst($mod))) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2 d-grid">
          <button type="submit" class="btn btn-outline-primary">Filter</button>
        </div>
      </form>
    </div>
    <div class="col-lg-3 d-flex justify-content-lg-end">
      <a href="<?= e(app_url('export.php?type=activity_logs&format=xlsx')) ?>" class="btn btn-outline-primary">
        <i class="bi bi-file-earmark-excel me-1"></i>Export Log (.xlsx)
      </a>
    </div>
  </div>
</div>

<div class="mmr-card">
  <div class="mmr-card-header d-flex justify-content-between align-items-center">
    <h5 class="fw-bold text-primary mb-0"><i class="bi bi-clock-history me-2"></i>Jejak Aktivitas Sistem (<?= count($logs) ?>)</h5>
  </div>
  <div class="table-responsive">
    <table class="table mmr-table align-middle">
      <thead>
        <tr>
          <th>Waktu</th>
          <th>Pengguna</th>
          <th>Aksi</th>
          <th>Modul</th>
          <th>Deskripsi Aktivitas</th>
          <th>IP</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($logs)): ?>
          <tr><td colspan="6" class="text-center py-5 text-secondary">Belum ada catatan aktivitas yang cocok.</td></tr>
        <?php else: ?>
          <?php foreach ($logs as $l): ?>
            <tr>
              <td class="text-nowrap small"><?= e(indo_date($l['created_at'], true)) ?></td>
              <td>
                <div class="fw-bold"><?= e($l['user_name']) ?></div>
                <div><?= role_badge($l['user_role']) ?></div>
              </td>
              <td><?= action_badge($l['action_type']) ?></td>
              <td><span class="badge bg-light text-dark border"><?= e($l['module']) ?></span></td>
              <td><?= e($l['description']) ?></td>
              <td class="small text-muted"><?= e($l['ip_address'] ?: '-') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/layout_footer.php'; ?>
