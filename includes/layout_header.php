<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

$settings = get_app_settings();
$user = current_user();
$currentScript = basename($_SERVER['PHP_SELF'] ?? 'dashboard.php');
$pageTitle = $pageTitle ?? 'Dashboard';

// Hitung jumlah laporan Menunggu Persetujuan untuk badge notifikasi Owner/Admin
$pendingApprovalCount = 0;
if ($user && in_array($user['role'], ['owner', 'admin'], true)) {
    try {
        $pendingApprovalCount = (int)db()->query("SELECT COUNT(*) FROM production_batches WHERE deleted_at IS NULL AND approval_status = 'Menunggu Persetujuan'")->fetchColumn();
    } catch (Throwable $e) {
        $pendingApprovalCount = 0;
    }
}

$trashTotalCount = 0;
if ($user && $user['role'] === 'admin') {
    try {
        $pdo = db();
        $trashTotalCount =
            (int)$pdo->query('SELECT COUNT(*) FROM raw_materials WHERE deleted_at IS NOT NULL')->fetchColumn() +
            (int)$pdo->query('SELECT COUNT(*) FROM products WHERE deleted_at IS NOT NULL')->fetchColumn() +
            (int)$pdo->query('SELECT COUNT(*) FROM production_batches WHERE deleted_at IS NOT NULL')->fetchColumn() +
            (int)$pdo->query('SELECT COUNT(*) FROM users WHERE deleted_at IS NOT NULL')->fetchColumn();
    } catch (Throwable $e) {
        $trashTotalCount = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> - <?= e($settings['store_name']) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(app_url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="mmr-backdrop" id="mmrBackdrop"></div>

<div class="mmr-wrapper">
  <!-- Sidebar Navigasi -->
  <aside class="mmr-sidebar" id="mmrSidebar">
    <div class="mmr-brand">
      <div class="mmr-brand-logo">🍪</div>
      <div class="min-w-0">
        <div class="mmr-brand-title text-truncate">MIMORII</div>
        <div class="mmr-brand-sub text-truncate">Sistem Biaya Produksi</div>
      </div>
    </div>

    <div class="mmr-nav-scroll">
      <div class="mmr-nav-group">Ringkasan</div>
      <a href="<?= e(app_url('dashboard.php')) ?>" class="mmr-nav-link <?= $currentScript === 'dashboard.php' ? 'active' : '' ?>">
        <i class="bi bi-speedometer2"></i>
        <span>Dashboard</span>
      </a>

      <div class="mmr-nav-group">Master Bahan & Produk</div>
      <a href="<?= e(app_url('materials.php')) ?>" class="mmr-nav-link <?= $currentScript === 'materials.php' ? 'active' : '' ?>">
        <i class="bi bi-box-seam"></i>
        <span>Data Bahan Baku</span>
      </a>
      <?php if (has_role(['admin', 'staff'])): ?>
      <a href="<?= e(app_url('materials_bulk.php')) ?>" class="mmr-nav-link <?= $currentScript === 'materials_bulk.php' ? 'active' : '' ?>">
        <i class="bi bi-table"></i>
        <span>Bulk Input Bahan</span>
      </a>
      <?php endif; ?>
      <a href="<?= e(app_url('products.php')) ?>" class="mmr-nav-link <?= $currentScript === 'products.php' ? 'active' : '' ?>">
        <i class="bi bi-bag-heart"></i>
        <span>Produk Cemilan</span>
      </a>

      <div class="mmr-nav-group">Produksi & HPP</div>
      <?php if (has_role(['admin', 'staff'])): ?>
      <a href="<?= e(app_url('production_form.php')) ?>" class="mmr-nav-link <?= $currentScript === 'production_form.php' ? 'active' : '' ?>">
        <i class="bi bi-calculator"></i>
        <span>Hitung Biaya Produksi</span>
      </a>
      <?php endif; ?>
      <a href="<?= e(app_url('productions.php')) ?>" class="mmr-nav-link <?= in_array($currentScript, ['productions.php', 'production_detail.php'], true) ? 'active' : '' ?>">
        <i class="bi bi-file-earmark-bar-graph"></i>
        <span>Laporan Produksi</span>
      </a>

      <?php if (has_role(['owner', 'admin'])): ?>
      <div class="mmr-nav-group">Persetujuan Owner</div>
      <a href="<?= e(app_url('approvals.php')) ?>" class="mmr-nav-link <?= $currentScript === 'approvals.php' ? 'active' : '' ?>">
        <i class="bi bi-patch-check"></i>
        <span class="flex-grow-1">Persetujuan Laporan</span>
        <?php if ($pendingApprovalCount > 0): ?>
          <span class="badge rounded-pill <?= $currentScript === 'approvals.php' ? 'bg-white text-primary' : 'bg-warning text-dark' ?>">
            <?= $pendingApprovalCount ?>
          </span>
        <?php endif; ?>
      </a>
      <?php endif; ?>

      <div class="mmr-nav-group">Keamanan & Sistem</div>
      <a href="<?= e(app_url('activity_logs.php')) ?>" class="mmr-nav-link <?= $currentScript === 'activity_logs.php' ? 'active' : '' ?>">
        <i class="bi bi-clock-history"></i>
        <span>Activity Log</span>
      </a>
      <?php if (has_role('admin')): ?>
      <a href="<?= e(app_url('trash.php')) ?>" class="mmr-nav-link <?= $currentScript === 'trash.php' ? 'active' : '' ?>">
        <i class="bi bi-trash3"></i>
        <span class="flex-grow-1">Riwayat Penghapusan</span>
        <?php if ($trashTotalCount > 0): ?>
          <span class="badge rounded-pill <?= $currentScript === 'trash.php' ? 'bg-white text-primary' : 'bg-secondary-subtle text-secondary' ?>">
            <?= $trashTotalCount ?>
          </span>
        <?php endif; ?>
      </a>
      <a href="<?= e(app_url('users.php')) ?>" class="mmr-nav-link <?= $currentScript === 'users.php' ? 'active' : '' ?>">
        <i class="bi bi-people"></i>
        <span>Akun Pengguna</span>
      </a>
      <a href="<?= e(app_url('settings.php')) ?>" class="mmr-nav-link <?= $currentScript === 'settings.php' ? 'active' : '' ?>">
        <i class="bi bi-gear"></i>
        <span>Pengaturan Toko</span>
      </a>
      <?php endif; ?>
    </div>

    <div class="mmr-sidebar-footer">
      <div class="d-flex align-items-center gap-2">
        <div class="mmr-emoji-avatar"><?= e($user['avatar_emoji'] ?? '👤') ?></div>
        <div class="min-w-0 flex-grow-1">
          <div class="fw-bold text-truncate small"><?= e($user['full_name'] ?? '') ?></div>
          <div><?= role_badge($user['role'] ?? 'staff') ?></div>
        </div>
      </div>
    </div>
  </aside>

  <!-- Main Workspace -->
  <div class="mmr-main">
    <header class="mmr-topbar no-print">
      <div class="d-flex align-items-center gap-3">
        <button class="btn btn-outline-primary d-lg-none" type="button" id="sidebarToggleBtn" aria-label="Buka Menu">
          <i class="bi bi-list fs-5"></i>
        </button>
        <div>
          <h1 class="h4 fw-bold text-primary mb-0"><?= e($pageTitle) ?></h1>
          <div class="small text-secondary d-none sm-block d-md-block"><?= e($settings['store_name']) ?> &bull; <?= e(indo_date(date('Y-m-d'))) ?></div>
        </div>
      </div>

      <div class="d-flex align-items-center gap-2">
        <?php if (has_role(['owner', 'admin']) && $pendingApprovalCount > 0): ?>
          <a href="<?= e(app_url('approvals.php')) ?>" class="btn btn-warning text-dark fw-semibold btn-sm px-3 py-2 rounded-3 d-none d-md-inline-flex align-items-center gap-2">
            <i class="bi bi-hourglass-split"></i>
            <span><?= $pendingApprovalCount ?> Menunggu Persetujuan</span>
          </a>
        <?php endif; ?>

        <div class="dropdown">
          <button class="btn btn-light border dropdown-toggle d-flex align-items-center gap-2 py-2 px-3" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <span><?= e($user['avatar_emoji'] ?? '👤') ?></span>
            <span class="d-none d-sm-inline fw-semibold"><?= e($user['username'] ?? '') ?></span>
          </button>
          <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3 mt-2 p-2">
            <li class="px-3 py-2 border-bottom mb-1">
              <div class="fw-bold"><?= e($user['full_name'] ?? '') ?></div>
              <div class="small text-muted"><?= e(strtoupper($user['role'] ?? '')) ?></div>
            </li>
            <li><a class="dropdown-item rounded-2 py-2" href="<?= e(app_url('profile.php')) ?>"><i class="bi bi-person-circle me-2 text-primary"></i>Profil & Password</a></li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <form method="POST" action="<?= e(app_url('logout.php')) ?>" class="m-0">
                <?= csrf_field() ?>
                <button type="submit" class="dropdown-item rounded-2 py-2 text-danger fw-semibold">
                  <i class="bi bi-box-arrow-right me-2"></i>Keluar (Logout)
                </button>
              </form>
            </li>
          </ul>
        </div>
      </div>
    </header>

    <main class="mmr-content">
      <?php foreach (get_flashes() as $flash): ?>
        <?php
          $type = $flash['type'] ?? 'info';
          $icon = $type === 'success' ? 'bi-check-circle-fill' : ($type === 'danger' ? 'bi-exclamation-triangle-fill' : ($type === 'warning' ? 'bi-exclamation-circle-fill' : 'bi-info-circle-fill'));
        ?>
        <div class="alert alert-<?= e($type) ?> alert-dismissible fade show border-0 shadow-sm rounded-3 d-flex align-items-center gap-2 mb-4" role="alert">
          <i class="bi <?= $icon ?> fs-5"></i>
          <div class="flex-grow-1 fw-medium"><?= e($flash['message']) ?></div>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
      <?php endforeach; ?>
