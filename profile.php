<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();
$pdo = db();
$pageTitle = 'Profil & Keamanan Akun';
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $emoji = trim($_POST['avatar_emoji'] ?? '👤') ?: '👤';

        if ($fullName === '') {
            set_flash('danger', 'Nama lengkap tidak boleh kosong.');
            redirect(app_url('profile.php'));
        }

        $stmt = $pdo->prepare('UPDATE users SET full_name = ?, email = ?, avatar_emoji = ? WHERE id = ?');
        $stmt->execute([$fullName, $email, $emoji, $user['id']]);
        $_SESSION['user']['full_name'] = $fullName;
        $_SESSION['user']['email'] = $email;
        $_SESSION['user']['avatar_emoji'] = $emoji;

        log_activity($pdo, 'edit', 'pengguna', $user['id'], 'Memperbarui profil akun pribadi.');
        set_flash('success', 'Profil Anda berhasil diperbarui.');
        redirect(app_url('profile.php'));
    }

    if ($action === 'change_password') {
        $oldPwd = (string)($_POST['old_password'] ?? '');
        $newPwd = (string)($_POST['new_password'] ?? '');
        $confirmPwd = (string)($_POST['confirm_password'] ?? '');

        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([$user['id']]);
        $currentHash = $stmt->fetchColumn();

        if (!password_verify($oldPwd, (string)$currentHash)) {
            set_flash('danger', 'Password lama yang Anda masukkan salah.');
            redirect(app_url('profile.php'));
        }
        if (strlen($newPwd) < 6) {
            set_flash('danger', 'Password baru minimal 6 karakter.');
            redirect(app_url('profile.php'));
        }
        if ($newPwd !== $confirmPwd) {
            set_flash('danger', 'Konfirmasi password baru tidak cocok.');
            redirect(app_url('profile.php'));
        }

        $newHash = password_hash($newPwd, PASSWORD_BCRYPT);
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, $user['id']]);
        log_activity($pdo, 'edit', 'pengguna', $user['id'], 'Mengubah password akun pribadi.');
        set_flash('success', 'Password berhasil diubah.');
        redirect(app_url('profile.php'));
    }
}

include __DIR__ . '/includes/layout_header.php';
?>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="mmr-card p-4">
      <h5 class="fw-bold text-primary mb-3">Informasi Profil</h5>
      <form method="POST" class="d-grid gap-3">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_profile">
        <div>
          <label class="form-label">Avatar Emoji</label>
          <select name="avatar_emoji" class="form-select">
            <?php foreach (['🛡️' => 'Perisai', '👩‍🍳' => 'Staff Produksi', '👨‍🍳' => 'Koki', '👑' => 'Owner', '🍪' => 'Cookies', '👤' => 'Umum'] as $em => $lbl): ?>
              <option value="<?= e($em) ?>" <?= ($user['avatar_emoji'] ?? '') === $em ? 'selected' : '' ?>><?= e($em . ' ' . $lbl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="form-label">Username</label>
          <input type="text" class="form-control bg-light" value="<?= e($user['username']) ?>" disabled>
        </div>
        <div>
          <label class="form-label">Nama Lengkap</label>
          <input type="text" name="full_name" class="form-control" value="<?= e($user['full_name']) ?>" required>
        </div>
        <div>
          <label class="form-label">Email</label>
          <input type="email" name="email" class="form-control" value="<?= e($user['email'] ?? '') ?>">
        </div>
        <div>
          <button type="submit" class="btn btn-primary px-4">Simpan Profil</button>
        </div>
      </form>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="mmr-card p-4">
      <h5 class="fw-bold text-primary mb-3">Ganti Password</h5>
      <form method="POST" class="d-grid gap-3">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="change_password">
        <div>
          <label class="form-label">Password Lama</label>
          <input type="password" name="old_password" class="form-control" required>
        </div>
        <div>
          <label class="form-label">Password Baru</label>
          <input type="password" name="new_password" class="form-control" minlength="6" required>
        </div>
        <div>
          <label class="form-label">Ulangi Password Baru</label>
          <input type="password" name="confirm_password" class="form-control" minlength="6" required>
        </div>
        <div>
          <button type="submit" class="btn btn-outline-primary px-4">Perbarui Password</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/layout_footer.php'; ?>
