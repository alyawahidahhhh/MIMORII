<?php
/**
 * Konfigurasi Utama Aplikasi MIMORII
 */

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

define('APP_NAME', 'MIMORII');
define('APP_TITLE', 'MIMORII - Sistem Biaya Produksi');
define('APP_VERSION', '1.0.0');
define('BASE_PATH', dirname(__DIR__));

// Deteksi base URL otomatis agar berjalan mulus di http://localhost/MIMORII maupun virtual host
if (!defined('BASE_URL')) {
    $scriptName = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_NAME']) : '';
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim(str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: ''), '/') : '';
    $appRoot = rtrim(str_replace('\\', '/', realpath(BASE_PATH) ?: BASE_PATH), '/');

    if ($docRoot !== '' && strpos($appRoot, $docRoot) === 0) {
        $relative = substr($appRoot, strlen($docRoot));
        define('BASE_URL', $relative === '' ? '' : $relative);
    } else {
        $dir = rtrim(dirname($scriptName), '/');
        define('BASE_URL', ($dir === '.' || $dir === '\\') ? '' : $dir);
    }
}

function app_url($path = '')
{
    $path = ltrim($path, '/');
    return (BASE_URL === '' ? '' : BASE_URL) . '/' . $path;
}
