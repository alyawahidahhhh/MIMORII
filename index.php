<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    redirect(app_url('dashboard.php'));
}
redirect(app_url('login.php'));
