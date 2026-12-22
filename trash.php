<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_role('admin');
$pdo = db();
$pageTitle = 'Riwayat Penghapusan (Soft Delete)';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $table = $_POST['table'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    $tableMap = [
        'raw_materials' => ['module' => 'bahan_baku', 'label_col' => 'name'],
        'products' => ['module' => 'produk', 'label_col' => 'name'],
        'production_batches' => ['module' => 'produksi', 'label_col' => 'batch_code'],
        'users' => ['module' => 'pengguna', 'label_col' => 'full_name'],
    ];

    if (!isset($tableMap[$table]) || $id <= 0) {
        set_flash('danger', 'Permintaan pemulihan data tidak valid.');
        redirect(app_url('trash.php'));
    }

    $cfg = $tableMap[$table];
    $stmt = $pdo->prepare("SELECT `{$cfg['label_col']}` AS lbl FROM `{$table}` WHERE id = ? AND deleted_at IS NOT NULL");
    $stmt->execute([$id]);
    $labelVal = $stmt->fetchColumn();

    if (!$labelVal) {
        set_flash('warning', 'Data tidak ditemukan di Riwayat Penghapusan.');
        redirect(app_url('trash.php'));
    }

    if ($action === 'restore') {
        if (restore_record($pdo, $table, $id, $cfg['module'], $cfg['module'] . ' ' . $labelVal)) {
            set_flash('success', "Data {$labelVal} berhasil dipulihkan (Restore) dan aktif kembali.");
        }
    } elseif ($action === 'purge') {
        if ($table === 'users' && $id === (int)current_user()['id']) {
            set_flash('danger', 'Tidak dapat menghapus akun sendiri.');
            redirect(app_url('trash.php'));
        }
        try {
            $del = $pdo->prepare("DELETE FROM `{$table}` WHERE id = ? AND deleted_at IS NOT NULL");
            $del->execute([$id]);
            log_activity($pdo, 'hapus_permanen', $cfg['module'], $id, "Menghapus permanen {$cfg['module']} {$labelVal} dari Riwayat Penghapusan.");
            set_flash('info', "Data {$labelVal} telah dihapus secara permanen.");
        } catch (PDOException $e) {
            set_flash('danger', 'Data tidak dapat dihapus permanen karena masih berelasi dengan riwayat produksi lain.');
        }
    }
    redirect(app_url('trash.php?tab=' . urlencode($_POST['tab'] ?? 'all')));
}

$deletedMaterials = $pdo->query('SELECT * FROM raw_materials WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC')->fetchAll();
$deletedProducts = $pdo->query('SELECT * FROM products WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC')->fetchAll();
$deletedBatches = $pdo->query('
    SELECT pb.*, p.name AS product_name, p.icon_emoji
    FROM production_batches pb
    LEFT JOIN products p ON p.id = pb.product_id
    WHERE pb.deleted_at IS NOT NULL
    ORDER BY pb.deleted_at DESC
')->fetchAll();
$deletedUsers = $pdo->query('SELECT * FROM users WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC')->fetchAll();

$totalTrash = count($deletedMaterials) + count($deletedProducts) + count($deletedBatches) + count($deletedUsers);

include __DIR__ . '/includes/layout_header.php';
?>

<div class="mmr-card p-4 mb-4 border-0" style="background: linear-gradient(135deg, #ffffff 0%, #eff6ff 100%); border: 1px solid #bfdbfe !important;">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div class="d-flex align-items-center gap-3">
      <div class="mmr-emoji-avatar lg">🛡️</div>
      <div>
        <h4 class="fw-bold text-primary mb-1">Riwayat Penghapusan &amp; Pemulihan Data (Soft Delete)</h4>
        <p class="text-secondary mb-0">Semua data yang dihapus tetap tersimpan aman bersama waktu penghapusan dan nama pengguna penghapus. Admin dapat memulihkan (Restore) kapan saja.</p>
      </div>
    </div>
    <span class="badge bg-primary fs-6 px-3 py-2 rounded-pill"><?= $totalTrash ?> Data Terarsip</span>
  </div>
</div>

<?php if ($totalTrash === 0): ?>
  <div class="mmr-card p-5 text-center text-secondary">
    <div style="font-size:3rem;">✨</div>
    <h5 class="fw-bold text-dark mt-2">Riwayat Penghapusan Kosong</h5>
    <p class="mb-0">Belum ada data bahan baku, produk, laporan produksi, atau pengguna yang dihapus.</p>
  </div>
<?php else: ?>
  <div class="d-grid gap-4">
    <!-- 1. Bahan Baku Terhapus -->
    <?php if (!empty($deletedMaterials)): ?>
      <div class="mmr-card">
        <div class="mmr-card-header">
          <h5 class="fw-bold text-primary mb-0">🥣 Bahan Baku Terhapus (<?= count($deletedMaterials) ?>)</h5>
        </div>
        <div class="table-responsive">
          <table class="table mmr-table align-middle">
            <thead>
              <tr>
                <th>Bahan Baku</th>
                <th>Kategori &amp; Harga</th>
                <th>Dihapus Oleh</th>
                <th>Tanggal &amp; Jam Hapus</th>
                <th class="text-end">Aksi Admin</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($deletedMaterials as $m): ?>
                <tr>
                  <td>
                    <div class="d-flex align-items-center gap-2">
                      <span class="mmr-emoji-avatar"><?= e($m['icon_emoji']) ?></span>
                      <div>
                        <div class="fw-bold"><?= e($m['name']) ?></div>
                        <div class="small text-secondary"><?= e($m['code']) ?></div>
                      </div>
                    </div>
                  </td>
                  <td><?= e($m['category']) ?> &bull; <strong><?= e(rupiah($m['unit_price'])) ?>/<?= e($m['unit']) ?></strong></td>
                  <td><strong><?= e($m['deleted_by_name'] ?: '-') ?></strong></td>
                  <td><?= e(indo_date($m['deleted_at'], true)) ?></td>
                  <td class="text-end text-nowrap">
                    <form method="POST" class="d-inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="restore">
                      <input type="hidden" name="table" value="raw_materials">
                      <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-success fw-semibold"><i class="bi bi-arrow-counterclockwise me-1"></i>Restore</button>
                    </form>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Hapus permanen data ini? Tindakan tidak dapat dibatalkan.');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="purge">
                      <input type="hidden" name="table" value="raw_materials">
                      <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-x-circle"></i></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>

    <!-- 2. Produk Terhapus -->
    <?php if (!empty($deletedProducts)): ?>
      <div class="mmr-card">
        <div class="mmr-card-header">
          <h5 class="fw-bold text-primary mb-0">🍪 Produk Cemilan Terhapus (<?= count($deletedProducts) ?>)</h5>
        </div>
        <div class="table-responsive">
          <table class="table mmr-table align-middle">
            <thead>
              <tr>
                <th>Produk Cemilan</th>
                <th>Harga Jual</th>
                <th>Dihapus Oleh</th>
                <th>Tanggal &amp; Jam Hapus</th>
                <th class="text-end">Aksi Admin</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($deletedProducts as $p): ?>
                <tr>
                  <td>
                    <div class="d-flex align-items-center gap-2">
                      <span class="mmr-emoji-avatar"><?= e($p['icon_emoji']) ?></span>
                      <div>
                        <div class="fw-bold"><?= e($p['name']) ?></div>
                        <div class="small text-secondary"><?= e($p['code']) ?> &bull; <?= e($p['unit']) ?></div>
                      </div>
                    </div>
                  </td>
                  <td class="fw-bold"><?= e(rupiah($p['selling_price'])) ?></td>
                  <td><strong><?= e($p['deleted_by_name'] ?: '-') ?></strong></td>
                  <td><?= e(indo_date($p['deleted_at'], true)) ?></td>
                  <td class="text-end text-nowrap">
                    <form method="POST" class="d-inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="restore">
                      <input type="hidden" name="table" value="products">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-success fw-semibold"><i class="bi bi-arrow-counterclockwise me-1"></i>Restore</button>
                    </form>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Hapus permanen produk ini?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="purge">
                      <input type="hidden" name="table" value="products">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-x-circle"></i></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>

    <!-- 3. Laporan Produksi Terhapus -->
    <?php if (!empty($deletedBatches)): ?>
      <div class="mmr-card">
        <div class="mmr-card-header">
          <h5 class="fw-bold text-primary mb-0">📊 Laporan Biaya Produksi Terhapus (<?= count($deletedBatches) ?>)</h5>
        </div>
        <div class="table-responsive">
          <table class="table mmr-table align-middle">
            <thead>
              <tr>
                <th>Kode &amp; Produk</th>
                <th>Total Biaya &amp; HPP</th>
                <th>Dihapus Oleh</th>
                <th>Tanggal &amp; Jam Hapus</th>
                <th class="text-end">Aksi Admin</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($deletedBatches as $b): ?>
                <tr>
                  <td>
                    <div class="fw-bold text-primary"><?= e($b['batch_code']) ?></div>
                    <div class="small text-secondary"><?= e(($b['icon_emoji'] ?? '🍪') . ' ' . ($b['product_name'] ?? '-')) ?> &bull; <?= e($b['production_period']) ?></div>
                  </td>
                  <td>
                    <div class="fw-bold"><?= e(rupiah($b['total_production_cost'])) ?></div>
                    <div class="small text-secondary">HPP: <?= e(rupiah($b['hpp_per_unit'])) ?>/unit</div>
                  </td>
                  <td><strong><?= e($b['deleted_by_name'] ?: '-') ?></strong></td>
                  <td><?= e(indo_date($b['deleted_at'], true)) ?></td>
                  <td class="text-end text-nowrap">
                    <form method="POST" class="d-inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="restore">
                      <input type="hidden" name="table" value="production_batches">
                      <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-success fw-semibold"><i class="bi bi-arrow-counterclockwise me-1"></i>Restore</button>
                    </form>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Hapus permanen laporan produksi ini?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="purge">
                      <input type="hidden" name="table" value="production_batches">
                      <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-x-circle"></i></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>

    <!-- 4. Pengguna Terhapus -->
    <?php if (!empty($deletedUsers)): ?>
      <div class="mmr-card">
        <div class="mmr-card-header">
          <h5 class="fw-bold text-primary mb-0">👤 Akun Pengguna Terhapus (<?= count($deletedUsers) ?>)</h5>
        </div>
        <div class="table-responsive">
          <table class="table mmr-table align-middle">
            <thead>
              <tr>
                <th>Pengguna</th>
                <th>Role</th>
                <th>Dihapus Oleh</th>
                <th>Tanggal &amp; Jam Hapus</th>
                <th class="text-end">Aksi Admin</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($deletedUsers as $u): ?>
                <tr>
                  <td>
                    <div class="fw-bold"><?= e($u['avatar_emoji'] . ' ' . $u['full_name']) ?></div>
                    <div class="small text-secondary">@<?= e($u['username']) ?></div>
                  </td>
                  <td><?= role_badge($u['role']) ?></td>
                  <td><strong><?= e($u['deleted_by_name'] ?: '-') ?></strong></td>
                  <td><?= e(indo_date($u['deleted_at'], true)) ?></td>
                  <td class="text-end text-nowrap">
                    <form method="POST" class="d-inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="restore">
                      <input type="hidden" name="table" value="users">
                      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-success fw-semibold"><i class="bi bi-arrow-counterclockwise me-1"></i>Restore</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/layout_footer.php'; ?>
