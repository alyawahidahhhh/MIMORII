<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_role('admin');
$pdo = db();
$pageTitle = 'Manajemen Akun Pengguna';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $username = strtolower(trim($_POST['username'] ?? ''));
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role = in_array($_POST['role'] ?? '', ['admin', 'staff', 'owner'], true) ? $_POST['role'] : 'staff';
        $emoji = trim($_POST['avatar_emoji'] ?? '👤') ?: '👤';
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $password = (string)($_POST['password'] ?? '');

        if ($username === '' || $fullName === '') {
            set_flash('danger', 'Username dan Nama Lengkap wajib diisi.');
            redirect(app_url('users.php'));
        }

        try {
            if ($action === 'create') {
                if (strlen($password) < 6) {
                    set_flash('danger', 'Password minimal 6 karakter.');
                    redirect(app_url('users.php'));
                }
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = $pdo->prepare('INSERT INTO users (username, full_name, email, password_hash, role, avatar_emoji, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$username, $fullName, $email, $hash, $role, $emoji, $isActive]);
                $newId = (int)$pdo->lastInsertId();
                log_activity($pdo, 'tambah', 'pengguna', $newId, "Menambahkan akun pengguna @{$username} ({$fullName}) sebagai {$role}.");
                set_flash('success', "Akun {$fullName} berhasil dibuat.");
            } else {
                if ($id === (int)current_user()['id'] && ($isActive === 0 || $role !== 'admin')) {
                    set_flash('warning', 'Anda tidak dapat menonaktifkan atau menurunkan role akun Anda sendiri.');
                    redirect(app_url('users.php'));
                }
                if ($password !== '') {
                    if (strlen($password) < 6) {
                        set_flash('danger', 'Password baru minimal 6 karakter.');
                        redirect(app_url('users.php'));
                    }
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $stmt = $pdo->prepare('UPDATE users SET username=?, full_name=?, email=?, password_hash=?, role=?, avatar_emoji=?, is_active=? WHERE id=? AND deleted_at IS NULL');
                    $stmt->execute([$username, $fullName, $email, $hash, $role, $emoji, $isActive, $id]);
                } else {
                    $stmt = $pdo->prepare('UPDATE users SET username=?, full_name=?, email=?, role=?, avatar_emoji=?, is_active=? WHERE id=? AND deleted_at IS NULL');
                    $stmt->execute([$username, $fullName, $email, $role, $emoji, $isActive, $id]);
                }
                log_activity($pdo, 'edit', 'pengguna', $id, "Memperbarui data akun pengguna @{$username} ({$fullName}).");
                set_flash('success', "Data pengguna {$fullName} berhasil diperbarui.");
            }
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                set_flash('danger', "Username @{$username} sudah digunakan.");
            } else {
                set_flash('danger', 'Gagal menyimpan pengguna: ' . $e->getMessage());
            }
        }
        redirect(app_url('users.php'));
    }

    if ($action === 'soft_delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)current_user()['id']) {
            set_flash('danger', 'Anda tidak dapat menghapus akun yang sedang digunakan login.');
            redirect(app_url('users.php'));
        }
        $stmt = $pdo->prepare('SELECT username, full_name FROM users WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if ($row && soft_delete_record($pdo, 'users', $id, 'pengguna', "akun @{$row['username']} ({$row['full_name']})")) {
            set_flash('success', "Akun {$row['full_name']} dipindahkan ke Riwayat Penghapusan.");
        }
        redirect(app_url('users.php'));
    }
}

$users = $pdo->query('SELECT * FROM users WHERE deleted_at IS NULL ORDER BY FIELD(role, "admin", "owner", "staff"), full_name ASC')->fetchAll();

include __DIR__ . '/includes/layout_header.php';
?>

<div class="mmr-card p-3 p-md-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
  <div>
    <h5 class="fw-bold text-primary mb-1">Kelola Akun Admin, Staff &amp; Owner</h5>
    <div class="small text-secondary">Atur hak akses pengguna aplikasi biaya produksi MIMORII.</div>
  </div>
  <button type="button" class="btn btn-primary" onclick="openAddUserModal()">
    <i class="bi bi-person-plus me-1"></i>Tambah Akun Baru
  </button>
</div>

<div class="mmr-card">
  <div class="table-responsive">
    <table class="table mmr-table align-middle">
      <thead>
        <tr>
          <th>Pengguna</th>
          <th>Username &amp; Email</th>
          <th>Role / Hak Akses</th>
          <th>Status</th>
          <th>Login Terakhir</th>
          <th class="text-end">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td>
              <div class="d-flex align-items-center gap-3">
                <div class="mmr-emoji-avatar"><?= e($u['avatar_emoji']) ?></div>
                <div class="fw-bold"><?= e($u['full_name']) ?></div>
              </div>
            </td>
            <td>
              <div class="fw-semibold text-primary">@<?= e($u['username']) ?></div>
              <div class="small text-secondary"><?= e($u['email'] ?: '-') ?></div>
            </td>
            <td><?= role_badge($u['role']) ?></td>
            <td>
              <?php if ((int)$u['is_active'] === 1): ?>
                <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-1">Aktif</span>
              <?php else: ?>
                <span class="badge bg-secondary-subtle text-secondary border px-3 py-1">Nonaktif</span>
              <?php endif; ?>
            </td>
            <td class="small text-secondary"><?= e($u['last_login_at'] ? indo_date($u['last_login_at'], true) : 'Belum pernah') ?></td>
            <td class="text-end text-nowrap">
              <button type="button" class="btn btn-sm btn-outline-primary me-1"
                onclick='openEditUserModal(<?= json_encode([
                    "id" => $u["id"],
                    "username" => $u["username"],
                    "full_name" => $u["full_name"],
                    "email" => $u["email"],
                    "role" => $u["role"],
                    "avatar_emoji" => $u["avatar_emoji"],
                    "is_active" => $u["is_active"],
                ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                <i class="bi bi-pencil-square me-1"></i>Edit
              </button>
              <?php if ((int)$u['id'] !== (int)current_user()['id']): ?>
                <button type="button" class="btn btn-sm btn-outline-danger"
                  data-bs-toggle="modal" data-bs-target="#confirmSoftDeleteModal"
                  data-id="<?= (int)$u['id'] ?>"
                  data-name="<?= e($u['full_name'] . ' (@' . $u['username'] . ')') ?>">
                  <i class="bi bi-trash3"></i>
                </button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal Tambah / Edit Pengguna -->
<div class="modal fade" id="userFormModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow rounded-4">
      <div class="modal-header bg-primary text-white rounded-top-4">
        <h5 class="modal-title fw-bold" id="userModalTitle">👤 Tambah Akun Pengguna</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" id="usrAction" value="create">
        <input type="hidden" name="id" id="usrId" value="">
        <div class="modal-body p-4 d-grid gap-3">
          <div>
            <label class="form-label">Avatar Emoji</label>
            <select name="avatar_emoji" id="usrEmoji" class="form-select">
              <option value="🛡️">🛡️ Admin / Keamanan</option>
              <option value="👩‍🍳">👩‍🍳 Staff Produksi</option>
              <option value="👨‍🍳">👨‍🍳 Koki / Produksi</option>
              <option value="👑">👑 Owner MIMORII</option>
              <option value="👤">👤 Umum</option>
            </select>
          </div>
          <div>
            <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
            <input type="text" name="full_name" id="usrFullName" class="form-control" required>
          </div>
          <div class="row g-2">
            <div class="col-6">
              <label class="form-label">Username <span class="text-danger">*</span></label>
              <input type="text" name="username" id="usrUsername" class="form-control" required>
            </div>
            <div class="col-6">
              <label class="form-label">Role / Hak Akses</label>
              <select name="role" id="usrRole" class="form-select">
                <option value="staff">Staff</option>
                <option value="owner">Owner</option>
                <option value="admin">Admin</option>
              </select>
            </div>
          </div>
          <div>
            <label class="form-label">Email</label>
            <input type="email" name="email" id="usrEmail" class="form-control" placeholder="opsional@mimorii.id">
          </div>
          <div>
            <label class="form-label">Password <span class="small text-secondary" id="usrPwdHint">(Minimal 6 karakter)</span></label>
            <input type="password" name="password" id="usrPassword" class="form-control">
          </div>
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" name="is_active" id="usrActive" value="1" checked>
            <label class="form-check-label fw-semibold" for="usrActive">Akun Aktif</label>
          </div>
        </div>
        <div class="modal-footer border-0 bg-light rounded-bottom-4">
          <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary px-4">Simpan Akun</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php
$extraScripts = '<script>
let usrModalObj = null;
function getUsrModal() {
  if (!usrModalObj) usrModalObj = new bootstrap.Modal(document.getElementById("userFormModal"));
  return usrModalObj;
}
function openAddUserModal() {
  document.getElementById("userModalTitle").textContent = "👤 Tambah Akun Pengguna";
  document.getElementById("usrAction").value = "create";
  document.getElementById("usrId").value = "";
  document.getElementById("usrFullName").value = "";
  document.getElementById("usrUsername").value = "";
  document.getElementById("usrEmail").value = "";
  document.getElementById("usrRole").value = "staff";
  document.getElementById("usrEmoji").value = "👩‍🍳";
  document.getElementById("usrPassword").value = "";
  document.getElementById("usrPassword").required = true;
  document.getElementById("usrPwdHint").textContent = "(Wajib, minimal 6 karakter)";
  document.getElementById("usrActive").checked = true;
  getUsrModal().show();
}
function openEditUserModal(u) {
  document.getElementById("userModalTitle").textContent = "✏️ Edit Akun Pengguna";
  document.getElementById("usrAction").value = "update";
  document.getElementById("usrId").value = u.id;
  document.getElementById("usrFullName").value = u.full_name || "";
  document.getElementById("usrUsername").value = u.username || "";
  document.getElementById("usrEmail").value = u.email || "";
  document.getElementById("usrRole").value = u.role || "staff";
  document.getElementById("usrEmoji").value = u.avatar_emoji || "👤";
  document.getElementById("usrPassword").value = "";
  document.getElementById("usrPassword").required = false;
  document.getElementById("usrPwdHint").textContent = "(Kosongkan jika tidak ingin mengganti password)";
  document.getElementById("usrActive").checked = Number(u.is_active) === 1;
  getUsrModal().show();
}
</script>';
include __DIR__ . '/includes/layout_footer.php';
?>
