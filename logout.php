<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    logout_user();
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    set_flash('info', 'Anda telah keluar dari sistem MIMORII.');
    redirect(app_url('login.php'));
}

redirect(app_url('dashboard.php'));
