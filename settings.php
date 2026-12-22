<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_role('admin');
$pdo = db();
$pageTitle = 'Pengaturan Aplikasi MIMORII';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $keys = [
        'store_name', 'store_tagline', 'store_address', 'store_phone',
        'owner_title', 'batch_prefix', 'material_prefix', 'product_prefix', 'report_footer_note'
    ];
    $stmt = $pdo->prepare('UPDATE app_settings SET setting_value = ?, updated_by = ? WHERE setting_key = ?');
    foreach ($keys as $k) {
        if (isset($_POST[$k])) {
            $stmt->execute([trim((string)$_POST[$k]), current_user()['id'], $k]);
        }
    }
    log_activity($pdo, 'edit', 'pengaturan', null, 'Memperbarui pengaturan identitas toko & format laporan MIMORII.');
    set_flash('success', 'Pengaturan aplikasi berhasil disimpan.');
    redirect(app_url('settings.php'));
}

$rows = $pdo->query('SELECT * FROM app_settings ORDER BY id ASC')->fetchAll();

include __DIR__ . '/includes/layout_header.php';
?>

<div class="mmr-card p-4 p-md-5" style="max-width: 820px;">
  <div class="d-flex align-items-center gap-3 mb-4 pb-3 border-bottom">
    <div class="mmr-emoji-avatar lg">⚙️</div>
    <div>
      <h4 class="fw-bold text-primary mb-0">Pengaturan Identitas Usaha &amp; Laporan</h4>
      <div class="text-secondary">Nilai ini digunakan pada kop laporan cetak, export PDF, export Excel, dan kode otomatis.</div>
    </div>
  </div>

  <form method="POST" class="d-grid gap-3">
    <?= csrf_field() ?>
    <?php foreach ($rows as $r): ?>
      <div>
        <label class="form-label"><?= e($r['setting_label']) ?></label>
        <?php if (strlen((string)$r['setting_value']) > 80 || $r['setting_key'] === 'report_footer_note'): ?>
          <textarea name="<?= e($r['setting_key']) ?>" class="form-control" rows="2"><?= e($r['setting_value']) ?></textarea>
        <?php else: ?>
          <input type="text" name="<?= e($r['setting_key']) ?>" class="form-control" value="<?= e($r['setting_value']) ?>">
        <?php endif; ?>
      </div>
    <?php endforeach; ?>

    <div class="pt-2">
      <button type="submit" class="btn btn-primary btn-lg px-4">
        <i class="bi bi-save me-2"></i>Simpan Pengaturan
      </button>
    </div>
  </form>
</div>

<?php include __DIR__ . '/includes/layout_footer.php'; ?>
