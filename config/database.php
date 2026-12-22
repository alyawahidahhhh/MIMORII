<?php
/**
 * Konfigurasi & Koneksi Database MySQL (PDO)
 */

define('DB_HOST', getenv('MIMORII_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('MIMORII_DB_PORT') ?: '3306');
define('DB_NAME', getenv('MIMORII_DB_NAME') ?: 'mimorii_db');
define('DB_USER', getenv('MIMORII_DB_USER') ?: 'root');
define('DB_PASS', getenv('MIMORII_DB_PASS') !== false ? getenv('MIMORII_DB_PASS') : '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Mengembalikan instance PDO tunggal
 * @return PDO
 */
function db()
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return $pdo;
    } catch (PDOException $e) {
        http_response_code(500);
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Koneksi Database Gagal - MIMORII</title>';
        echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">';
        echo '</head><body class="bg-light d-flex align-items-center justify-content-center min-vh-100 p-3">';
        echo '<div class="card shadow-sm border-0 rounded-4 p-4" style="max-width:560px;">';
        echo '<h4 class="text-primary fw-bold mb-2">⚠️ Koneksi Database Belum Siap</h4>';
        echo '<p class="text-secondary mb-3">Aplikasi <strong>MIMORII</strong> tidak dapat terhubung ke database MySQL <code>' . htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') . '</code>.</p>';
        echo '<ol class="small text-dark ps-3 mb-3">';
        echo '<li>Pastikan layanan <strong>MySQL</strong> di XAMPP Control Panel sudah berstatus <em>Running</em>.</li>';
        echo '<li>Buka <strong>phpMyAdmin</strong>, lalu import file <code>database/mimorii.sql</code>.</li>';
        echo '<li>Periksa konfigurasi host/user/password di <code>config/database.php</code> jika Anda mengubah password root MySQL.</li>';
        echo '</ol>';
        echo '<div class="alert alert-danger py-2 px-3 small mb-0">Detail Teknis: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</div>';
        echo '</div></body></html>';
        exit;
    }
}

/**
 * Mengambil seluruh pengaturan aplikasi dalam bentuk key => value
 * @return array
 */
function get_app_settings($refresh = false)
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }

    $defaults = [
        'store_name' => 'MIMORII Snack & Cemilan',
        'store_tagline' => 'Cemilan Renyah, Gurih & Berkualitas',
        'store_address' => 'Jl. Melati Indah No. 48, Bandung',
        'store_phone' => '0812-3456-7890',
        'owner_title' => 'Owner MIMORII Snack',
        'batch_prefix' => 'PRD-MMR',
        'material_prefix' => 'BHN',
        'product_prefix' => 'SNK',
        'report_footer_note' => 'Dokumen ini dihasilkan secara otomatis oleh Sistem Biaya Produksi MIMORII.',
    ];

    try {
        $stmt = db()->query('SELECT setting_key, setting_value FROM app_settings');
        $rows = $stmt->fetchAll();
        foreach ($rows as $row) {
            $defaults[$row['setting_key']] = $row['setting_value'];
        }
    } catch (Throwable $e) {
        // Gunakan nilai default jika tabel belum tersedia
    }

    $cache = $defaults;
    return $cache;
}
