<?php
/**
 * Fungsi Utilitas & Perhitungan Biaya Produksi MIMORII
 */

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirect($url)
{
    header('Location: ' . $url);
    exit;
}

function set_flash($type, $message)
{
    $_SESSION['flash_messages'][] = [
        'type' => $type,
        'message' => $message,
    ];
}

function get_flashes()
{
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $messages;
}

function rupiah($amount, $decimals = 0)
{
    $val = (float)$amount;
    $prefix = $val < 0 ? '-Rp ' : 'Rp ';
    return $prefix . number_format(abs($val), $decimals, ',', '.');
}

function format_number($amount, $decimals = 2)
{
    $val = (float)$amount;
    $formatted = number_format($val, $decimals, ',', '.');
    if ($decimals > 0) {
        $formatted = rtrim(rtrim($formatted, '0'), ',');
    }
    return $formatted;
}

function indo_date($dateStr, $withTime = false)
{
    if (empty($dateStr)) {
        return '-';
    }
    $ts = strtotime($dateStr);
    if ($ts === false) {
        return (string)$dateStr;
    }
    $months = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $d = (int)date('j', $ts);
    $m = $months[(int)date('n', $ts)] ?? date('M', $ts);
    $y = date('Y', $ts);
    $result = $d . ' ' . $m . ' ' . $y;
    if ($withTime) {
        $result .= ' • ' . date('H:i', $ts) . ' WIB';
    }
    return $result;
}

function status_badge($status)
{
    switch ($status) {
        case 'Disetujui':
            return '<span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3 py-2 fw-semibold">✅ Disetujui</span>';
        case 'Ditolak':
            return '<span class="badge rounded-pill bg-danger-subtle text-danger border border-danger-subtle px-3 py-2 fw-semibold">❌ Ditolak</span>';
        case 'Menunggu Persetujuan':
            return '<span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2 fw-semibold">⏳ Menunggu Persetujuan</span>';
        case 'Draft':
        default:
            return '<span class="badge rounded-pill bg-secondary-subtle text-secondary border border-secondary-subtle px-3 py-2 fw-semibold">📝 Draft</span>';
    }
}

function role_badge($role)
{
    switch ($role) {
        case 'admin':
            return '<span class="badge rounded-pill bg-primary text-white px-3 py-1">🛡️ Admin</span>';
        case 'owner':
            return '<span class="badge rounded-pill bg-info-subtle text-info-emphasis border border-info-subtle px-3 py-1">👑 Owner</span>';
        case 'staff':
        default:
            return '<span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle px-3 py-1">👩‍🍳 Staff</span>';
    }
}

function emoji_presets_materials()
{
    return [
        '🌾' => 'Tepung Terigu',
        '🥣' => 'Tapioka / Adonan',
        '🍢' => 'Baso / Olahan',
        '🧀' => 'Keju',
        '🍫' => 'Cokelat',
        '🍬' => 'Gula / Pemanis',
        '🧈' => 'Mentega / Butter',
        '🛢️' => 'Minyak Goreng',
        '🌶️' => 'Cabai / Pedas',
        '🍃' => 'Daun Jeruk / Rempah',
        '🧄' => 'Bawang / Bumbu',
        '🧂' => 'Garam / Kaldu',
        '🥚' => 'Telur',
        '🥛' => 'Susu / Krimer',
        '🥜' => 'Kacang / Almond',
        '🍌' => 'Pisang / Singkong',
        '🥔' => 'Kentang / Talas',
        '📦' => 'Kemasan / Pouch',
        '🏷️' => 'Stiker / Label',
        '🫙' => 'Toples / Botol',
    ];
}

function emoji_presets_products()
{
    return [
        '🌶️' => 'Snack Pedas / Basreng',
        '🍪' => 'Cookies / Kue Kering',
        '🍘' => 'Keripik / Kerupuk',
        '🍫' => 'Brownies / Cokelat',
        '🧀' => 'Snack Keju / Makaroni',
        '🥨' => 'Stik / Pretzel',
        '🍿' => 'Popcorn / Jagung',
        '🥟' => 'Pastel / Lumpia Kering',
        '🍩' => 'Donat / Kue Manis',
        '🥜' => 'Kacang Goreng / Oven',
        '🍌' => 'Keripik Pisang',
        '🍠' => 'Keripik Talas / Ubi',
        '🧁' => 'Snack Toples Spesial',
        '🎁' => 'Paket Hampers Cemilan',
    ];
}

function material_categories()
{
    return [
        'Bahan Utama',
        'Tepung & Adonan',
        'Perasa & Topping',
        'Bumbu & Rempah',
        'Lemak & Minyak',
        'Pemanis',
        'Kemasan',
        'Lainnya',
    ];
}

function product_categories()
{
    return [
        'Cemilan Gurih & Pedas',
        'Keripik',
        'Kue Kering',
        'Cemilan Manis',
        'Kacang & Biji',
        'Paket Hampers',
        'Lainnya',
    ];
}

function material_units()
{
    return ['kg', 'gram', 'liter', 'ml', 'pcs', 'bungkus', 'toples', 'ikat', 'dus'];
}

function product_units()
{
    return ['Pouch 100g', 'Pouch 150g', 'Pouch 250g', 'Toples 250g', 'Toples 500g', 'Box', 'Pcs', 'Pack'];
}

/**
 * Generate kode otomatis berikutnya (e.g., BHN-015, SNK-006, PRD-MMR-202612-005)
 */
function generate_next_code($pdo, $table, $column, $prefix, $padLength = 3)
{
    $allowedTables = ['raw_materials', 'products', 'production_batches'];
    if (!in_array($table, $allowedTables, true)) {
        return $prefix . '-' . str_pad('1', $padLength, '0', STR_PAD_LEFT);
    }

    $like = $prefix . '-%';
    $stmt = $pdo->prepare("SELECT `$column` FROM `$table` WHERE `$column` LIKE ? ORDER BY id DESC LIMIT 50");
    $stmt->execute([$like]);
    $maxNum = 0;
    while ($row = $stmt->fetch()) {
        $code = (string)$row[$column];
        $parts = explode('-', $code);
        $last = end($parts);
        if (ctype_digit($last)) {
            $num = (int)$last;
            if ($num > $maxNum) {
                $maxNum = $num;
            }
        }
    }
    return $prefix . '-' . str_pad((string)($maxNum + 1), $padLength, '0', STR_PAD_LEFT);
}

/**
 * Menghitung total biaya bahan baku, tenaga kerja, overhead, total produksi, dan HPP/unit.
 */
function calculate_production_totals($materials, $labors, $overheads, $quantityProduced)
{
    $totalMaterial = 0.0;
    $cleanMaterials = [];
    foreach ($materials as $item) {
        $qty = max(0.0, (float)($item['qty_used'] ?? 0));
        $price = max(0.0, (float)($item['unit_price'] ?? 0));
        $subtotal = round($qty * $price, 2);
        $totalMaterial += $subtotal;
        $item['qty_used'] = $qty;
        $item['unit_price'] = $price;
        $item['subtotal'] = $subtotal;
        $cleanMaterials[] = $item;
    }

    $totalLabor = 0.0;
    $cleanLabors = [];
    foreach ($labors as $item) {
        $workers = max(1, (int)($item['worker_count'] ?? 1));
        $duration = max(0.0, (float)($item['work_duration'] ?? 1));
        $rate = max(0.0, (float)($item['rate'] ?? 0));
        $subtotal = round($workers * $duration * $rate, 2);
        $totalLabor += $subtotal;
        $item['worker_count'] = $workers;
        $item['work_duration'] = $duration;
        $item['rate'] = $rate;
        $item['subtotal'] = $subtotal;
        $cleanLabors[] = $item;
    }

    $totalOverhead = 0.0;
    $cleanOverheads = [];
    foreach ($overheads as $item) {
        $amount = max(0.0, (float)($item['amount'] ?? 0));
        $totalOverhead += $amount;
        $item['amount'] = round($amount, 2);
        $cleanOverheads[] = $item;
    }

    $totalMaterial = round($totalMaterial, 2);
    $totalLabor = round($totalLabor, 2);
    $totalOverhead = round($totalOverhead, 2);
    $totalProduction = round($totalMaterial + $totalLabor + $totalOverhead, 2);
    $qtyProduced = max(0.01, (float)$quantityProduced);
    $hppPerUnit = round($totalProduction / $qtyProduced, 2);

    return [
        'materials' => $cleanMaterials,
        'labors' => $cleanLabors,
        'overheads' => $cleanOverheads,
        'total_material_cost' => $totalMaterial,
        'total_labor_cost' => $totalLabor,
        'total_overhead_cost' => $totalOverhead,
        'total_production_cost' => $totalProduction,
        'hpp_per_unit' => $hppPerUnit,
    ];
}

function sanitize_decimal($value)
{
    if (is_numeric($value)) {
        return (float)$value;
    }
    $str = trim((string)$value);
    $str = str_replace(['Rp', 'rp', ' ', "\xc2\xa0"], '', $str);
    // Tangani format angka Indonesia seperti 15.000,50 atau format standar 15000.50
    if (strpos($str, ',') !== false && strpos($str, '.') !== false) {
        if (strrpos($str, ',') > strrpos($str, '.')) {
            $str = str_replace('.', '', $str);
            $str = str_replace(',', '.', $str);
        } else {
            $str = str_replace(',', '', $str);
        }
    } elseif (strpos($str, ',') !== false) {
        $parts = explode(',', $str);
        if (strlen(end($parts)) === 3 && count($parts) > 1 && strlen($parts[0]) >= 1) {
            // Kemungkinan pemisah ribuan atau desimal
            $str = str_replace(',', '.', $str);
        } else {
            $str = str_replace(',', '.', $str);
        }
    }
    return is_numeric($str) ? (float)$str : 0.0;
}
