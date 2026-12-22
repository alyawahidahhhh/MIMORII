<?php
/**
 * Sistem Autentikasi, Session Security, CSRF, & Role-Based Access Control (RBAC)
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/logger.php';

function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf()
{
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        set_flash('danger', 'Sesi keamanan formulir tidak valid atau telah kedaluwarsa. Silakan ulangi kembali.');
        $ref = $_SERVER['HTTP_REFERER'] ?? app_url('dashboard.php');
        header('Location: ' . $ref);
        exit;
    }
}

function is_logged_in()
{
    return !empty($_SESSION['user']) && !empty($_SESSION['user']['id']);
}

function current_user()
{
    return $_SESSION['user'] ?? null;
}

function has_role($roles)
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    if (!is_array($roles)) {
        $roles = [$roles];
    }
    return in_array($user['role'], $roles, true);
}

function require_login()
{
    if (!is_logged_in()) {
        set_flash('warning', 'Silakan masuk terlebih dahulu untuk mengakses aplikasi MIMORII.');
        redirect(app_url('login.php'));
    }

    // Validasi ulang status akun di database setiap request agar akun nonaktif/dihapus langsung ditolak
    try {
        $stmt = db()->prepare('SELECT id, username, full_name, email, role, avatar_emoji, is_active, deleted_at FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$_SESSION['user']['id']]);
        $fresh = $stmt->fetch();
        if (!$fresh || (int)$fresh['is_active'] !== 1 || $fresh['deleted_at'] !== null) {
            unset($_SESSION['user']);
            set_flash('danger', 'Akun Anda telah dinonaktifkan atau dihapus. Hubungi Admin.');
            redirect(app_url('login.php'));
        }
        $_SESSION['user'] = [
            'id' => (int)$fresh['id'],
            'username' => $fresh['username'],
            'full_name' => $fresh['full_name'],
            'email' => $fresh['email'],
            'role' => $fresh['role'],
            'avatar_emoji' => $fresh['avatar_emoji'] ?: '👤',
        ];
    } catch (Throwable $e) {
        // Biarkan handler DB menangani jika terjadi gangguan koneksi
    }
}

function require_role($roles)
{
    require_login();
    if (!has_role($roles)) {
        http_response_code(403);
        $pageTitle = 'Akses Ditolak';
        include __DIR__ . '/layout_header.php';
        echo '<div class="card border-0 shadow-sm rounded-4 p-5 text-center my-4">';
        echo '<div style="font-size:3.5rem;">🔒</div>';
        echo '<h3 class="fw-bold text-primary mt-3">Akses Tidak Diizinkan</h3>';
        echo '<p class="text-secondary fs-5 mx-auto" style="max-width:520px;">Maaf, peran akun Anda (<strong>' . htmlspecialchars(strtoupper(current_user()['role']), ENT_QUOTES, 'UTF-8') . '</strong>) tidak memiliki hak akses untuk membuka halaman atau menjalankan tindakan ini.</p>';
        echo '<div class="mt-3"><a href="' . htmlspecialchars(app_url('dashboard.php'), ENT_QUOTES, 'UTF-8') . '" class="btn btn-primary btn-lg px-4 rounded-3">Kembali ke Dashboard</a></div>';
        echo '</div>';
        include __DIR__ . '/layout_footer.php';
        exit;
    }
}

function attempt_login($username, $password)
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([trim($username)]);
    $user = $stmt->fetch();

    if (!$user) {
        return ['success' => false, 'message' => 'Username tidak ditemukan atau akun telah dihapus.'];
    }
    if ((int)$user['is_active'] !== 1) {
        return ['success' => false, 'message' => 'Akun Anda sedang dinonaktifkan oleh Admin.'];
    }
    if (!password_verify($password, $user['password_hash'])) {
        return ['success' => false, 'message' => 'Password yang Anda masukkan salah.'];
    }

    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['user'] = [
        'id' => (int)$user['id'],
        'username' => $user['username'],
        'full_name' => $user['full_name'],
        'email' => $user['email'],
        'role' => $user['role'],
        'avatar_emoji' => $user['avatar_emoji'] ?: '👤',
    ];

    $upd = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
    $upd->execute([$user['id']]);

    log_activity($pdo, 'login', 'autentikasi', (int)$user['id'], 'Pengguna ' . $user['full_name'] . ' berhasil masuk ke sistem.', $_SESSION['user']);

    return ['success' => true, 'user' => $_SESSION['user']];
}

function logout_user()
{
    if (is_logged_in()) {
        $user = current_user();
        try {
            log_activity(db(), 'logout', 'autentikasi', (int)$user['id'], 'Pengguna ' . $user['full_name'] . ' keluar dari sistem.', $user);
        } catch (Throwable $e) {
        }
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
