<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    redirect(app_url('dashboard.php'));
}

$settings = get_app_settings();
$error = '';
$usernameVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $usernameVal = trim($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if ($usernameVal === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $result = attempt_login($usernameVal, $password);
        if ($result['success']) {
            set_flash('success', 'Selamat datang kembali, ' . $result['user']['full_name'] . '!');
            redirect(app_url('dashboard.php'));
        } else {
            $error = $result['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk - <?= e($settings['store_name']) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(app_url('assets/css/style.css')) ?>" rel="stylesheet">
  <style>
    body {
      background: radial-gradient(circle at top right, #dbeafe 0%, #eff6ff 45%, #ffffff 100%);
      min-height: 100vh;
    }
    .login-card {
      border: 1px solid #dbeafe;
      border-radius: 22px;
      box-shadow: 0 20px 50px rgba(30, 58, 138, 0.10);
      overflow: hidden;
    }
    .login-left {
      background: linear-gradient(155deg, #1e3a8a 0%, #1d4ed8 55%, #2563eb 100%);
      color: #ffffff;
    }
    .demo-account-btn {
      border: 1px solid #bfdbfe;
      background: #f8fbff;
      border-radius: 12px;
      transition: all 0.15s ease;
      cursor: pointer;
    }
    .demo-account-btn:hover {
      border-color: #2563eb;
      background: #eff6ff;
      transform: translateY(-1px);
    }
  </style>
</head>
<body class="d-flex align-items-center justify-content-center p-3 p-md-4">
  <div class="container" style="max-width: 980px;">
    <?php foreach (get_flashes() as $flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?> border-0 shadow-sm rounded-3 mb-3">
        <?= e($flash['message']) ?>
      </div>
    <?php endforeach; ?>

    <div class="card login-card bg-white">
      <div class="row g-0">
        <!-- Panel Kiri Biru -->
        <div class="col-lg-5 login-left p-4 p-md-5 d-flex flex-column justify-content-between">
          <div>
            <div class="d-inline-flex align-items-center gap-3 mb-4">
              <div class="mmr-brand-logo" style="width:56px;height:56px;font-size:1.9rem;">🍪</div>
              <div>
                <h2 class="fw-800 mb-0">MIMORII</h2>
                <div class="text-info-emphasis small text-white-50">Snack &amp; Cemilan</div>
              </div>
            </div>
            <h3 class="fw-bold mb-3">Aplikasi Pengelola Biaya Produksi &amp; HPP</h3>
            <p class="text-white-50 mb-4 fs-6">
              Hitung biaya bahan baku, tenaga kerja langsung, dan overhead pabrik secara otomatis, cepat, dan akurat untuk setiap batch cemilan MIMORII.
            </p>
          </div>

          <div class="bg-white bg-opacity-10 rounded-4 p-3 border border-white border-opacity-25">
            <div class="small fw-semibold mb-2">✨ Fitur Unggulan:</div>
            <ul class="list-unstyled small mb-0 d-grid gap-1 text-white-50">
              <li>✅ Bulk Input Bahan Baku &amp; Kalkulasi HPP Otomatis</li>
              <li>✅ Persetujuan Owner dengan Jejak Audit Lengkap</li>
              <li>✅ Export &amp; Import Excel (.xlsx / .xls) &amp; PDF</li>
              <li>✅ Soft Delete + Restore &amp; Activity Log</li>
            </ul>
          </div>
        </div>

        <!-- Panel Kanan Form Login -->
        <div class="col-lg-7 p-4 p-md-5">
          <div class="mb-4">
            <h4 class="fw-bold text-primary mb-1">Masuk ke Sistem</h4>
            <p class="text-secondary mb-0">Gunakan akun Admin, Staff, atau Owner untuk memulai.</p>
          </div>

          <?php if ($error !== ''): ?>
            <div class="alert alert-danger border-0 rounded-3 d-flex align-items-center gap-2">
              <i class="bi bi-exclamation-triangle-fill"></i>
              <span><?= e($error) ?></span>
            </div>
          <?php endif; ?>

          <form method="POST" autocomplete="off">
            <?= csrf_field() ?>
            <div class="mb-3">
              <label for="username" class="form-label">Username</label>
              <div class="input-group input-group-lg">
                <span class="input-group-text bg-light border-end-0 text-primary"><i class="bi bi-person"></i></span>
                <input type="text" class="form-control border-start-0" id="username" name="username" value="<?= e($usernameVal) ?>" placeholder="Masukkan username..." required autofocus>
              </div>
            </div>

            <div class="mb-4">
              <label for="password" class="form-label">Password</label>
              <div class="input-group input-group-lg">
                <span class="input-group-text bg-light border-end-0 text-primary"><i class="bi bi-lock"></i></span>
                <input type="password" class="form-control border-start-0 border-end-0" id="password" name="password" placeholder="Masukkan password..." required>
                <button class="btn btn-light border border-start-0 text-secondary" type="button" id="togglePasswordBtn" aria-label="Lihat Password">
                  <i class="bi bi-eye"></i>
                </button>
              </div>
            </div>

            <button type="submit" class="btn btn-primary btn-lg w-100 py-3 fw-bold shadow-sm">
              <i class="bi bi-box-arrow-in-right me-2"></i>Masuk Sekarang
            </button>
          </form>

          <!-- Akun Demo Cepat -->
          <div class="mt-4 pt-3 border-top">
            <div class="small fw-bold text-secondary mb-2">Klik akun demo untuk mengisi otomatis:</div>
            <div class="row g-2">
              <div class="col-sm-4">
                <button type="button" class="demo-account-btn w-100 p-2 text-start" onclick="fillDemo('admin','admin123')">
                  <div class="fw-bold text-primary small">🛡️ Admin</div>
                  <div class="text-muted" style="font-size:0.78rem;">admin / admin123</div>
                </button>
              </div>
              <div class="col-sm-4">
                <button type="button" class="demo-account-btn w-100 p-2 text-start" onclick="fillDemo('staff','staff123')">
                  <div class="fw-bold text-primary small">👩‍🍳 Staff</div>
                  <div class="text-muted" style="font-size:0.78rem;">staff / staff123</div>
                </button>
              </div>
              <div class="col-sm-4">
                <button type="button" class="demo-account-btn w-100 p-2 text-start" onclick="fillDemo('owner','owner123')">
                  <div class="fw-bold text-primary small">👑 Owner</div>
                  <div class="text-muted" style="font-size:0.78rem;">owner / owner123</div>
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <script>
    function fillDemo(u, p) {
      document.getElementById('username').value = u;
      document.getElementById('password').value = p;
    }
    document.getElementById('togglePasswordBtn').addEventListener('click', function () {
      const pwd = document.getElementById('password');
      const icon = this.querySelector('i');
      if (pwd.type === 'password') {
        pwd.type = 'text';
        icon.className = 'bi bi-eye-slash';
      } else {
        pwd.type = 'password';
        icon.className = 'bi bi-eye';
      }
    });
  </script>
</body>
</html>
