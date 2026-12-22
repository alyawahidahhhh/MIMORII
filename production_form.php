<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_role(['admin', 'staff']);
$pdo = db();
$settings = get_app_settings();

$editId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$preselectedProductId = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;
$isEdit = $editId > 0;

$batch = null;
$existingMaterials = [];
$existingLabors = [];
$existingOverheads = [];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM production_batches WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$editId]);
    $batch = $stmt->fetch();
    if (!$batch) {
        set_flash('danger', 'Data rencana/laporan produksi tidak ditemukan.');
        redirect(app_url('productions.php'));
    }
    if ($batch['approval_status'] === 'Disetujui' && !has_role('admin')) {
        set_flash('warning', 'Laporan yang sudah Disetujui Owner tidak dapat diubah oleh Staff.');
        redirect(app_url('production_detail.php?id=' . $editId));
    }

    $mStmt = $pdo->prepare('SELECT * FROM production_materials WHERE batch_id = ? ORDER BY id ASC');
    $mStmt->execute([$editId]);
    $existingMaterials = $mStmt->fetchAll();

    $lStmt = $pdo->prepare('SELECT * FROM production_labor_costs WHERE batch_id = ? ORDER BY id ASC');
    $lStmt->execute([$editId]);
    $existingLabors = $lStmt->fetchAll();

    $oStmt = $pdo->prepare('SELECT * FROM production_overhead_costs WHERE batch_id = ? ORDER BY id ASC');
    $oStmt->execute([$editId]);
    $existingOverheads = $oStmt->fetchAll();
}

$pageTitle = $isEdit ? 'Edit Perhitungan Produksi' : 'Hitung Biaya Produksi Baru';

// Ambil master produk & bahan baku
$products = $pdo->query('SELECT * FROM products WHERE deleted_at IS NULL ORDER BY name ASC')->fetchAll();
$rawMaterials = $pdo->query('SELECT * FROM raw_materials WHERE deleted_at IS NULL ORDER BY name ASC')->fetchAll();
$rawMaterialMap = [];
foreach ($rawMaterials as $rm) {
    $rawMaterialMap[(int)$rm['id']] = $rm;
}

// Handle Simpan / Ajukan Persetujuan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $postBatchId = (int)($_POST['batch_id'] ?? 0);
    $batchCode = strtoupper(trim($_POST['batch_code'] ?? ''));
    $productId = (int)($_POST['product_id'] ?? 0);
    $period = trim($_POST['production_period'] ?? '');
    $prodDate = trim($_POST['production_date'] ?? date('Y-m-d'));
    $qtyProduced = max(0.01, sanitize_decimal($_POST['quantity_produced'] ?? 1));
    $notes = trim($_POST['notes'] ?? '');
    $submitMode = ($_POST['submit_mode'] ?? 'submit') === 'draft' ? 'Draft' : 'Menunggu Persetujuan';

    if ($productId <= 0 || $period === '') {
        set_flash('danger', 'Produk cemilan dan periode produksi wajib diisi.');
        redirect(app_url('production_form.php' . ($postBatchId ? '?id=' . $postBatchId : '')));
    }

    // Validasi produk eksis
    $pCheck = $pdo->prepare('SELECT id, name FROM products WHERE id = ? AND deleted_at IS NULL');
    $pCheck->execute([$productId]);
    $productRow = $pCheck->fetch();
    if (!$productRow) {
        set_flash('danger', 'Produk yang dipilih tidak ditemukan.');
        redirect(app_url('production_form.php'));
    }

    if ($batchCode === '') {
        $prefix = ($settings['batch_prefix'] ?? 'PRD-MMR') . '-' . date('Ym', strtotime($prodDate ?: 'now'));
        $batchCode = generate_next_code($pdo, 'production_batches', 'batch_code', $prefix);
    }

    // Kumpulkan Bahan Baku
    $matIds = $_POST['mat_raw_id'] ?? [];
    $matNames = $_POST['mat_name'] ?? [];
    $matCodes = $_POST['mat_code'] ?? [];
    $matEmojis = $_POST['mat_emoji'] ?? [];
    $matUnits = $_POST['mat_unit'] ?? [];
    $matQtys = $_POST['mat_qty'] ?? [];
    $matPrices = $_POST['mat_price'] ?? [];

    $materialItems = [];
    for ($i = 0; $i < count($matNames); $i++) {
        $rmId = (int)($matIds[$i] ?? 0);
        $mName = trim((string)($matNames[$i] ?? ''));
        $qty = max(0, sanitize_decimal($matQtys[$i] ?? 0));
        $price = max(0, sanitize_decimal($matPrices[$i] ?? 0));

        if ($rmId > 0 && isset($rawMaterialMap[$rmId])) {
            $rm = $rawMaterialMap[$rmId];
            $mCode = $rm['code'];
            $mName = $mName !== '' ? $mName : $rm['name'];
            $mEmoji = $rm['icon_emoji'] ?: '🥣';
            $mUnit = trim((string)($matUnits[$i] ?? '')) ?: $rm['unit'];
        } else {
            $rmId = null;
            $mCode = trim((string)($matCodes[$i] ?? '')) ?: 'CUSTOM';
            $mEmoji = trim((string)($matEmojis[$i] ?? '')) ?: '🥣';
            $mUnit = trim((string)($matUnits[$i] ?? '')) ?: 'kg';
        }

        if ($mName === '' || $qty <= 0) {
            continue;
        }
        $materialItems[] = [
            'raw_material_id' => $rmId,
            'material_code' => $mCode,
            'material_name' => $mName,
            'material_emoji' => $mEmoji,
            'unit' => $mUnit,
            'qty_used' => $qty,
            'unit_price' => $price,
        ];
    }

    // Kumpulkan Tenaga Kerja Langsung
    $labRoles = $_POST['lab_role'] ?? [];
    $labWorkers = $_POST['lab_workers'] ?? [];
    $labDurations = $_POST['lab_duration'] ?? [];
    $labDurUnits = $_POST['lab_dur_unit'] ?? [];
    $labRates = $_POST['lab_rate'] ?? [];
    $labNotes = $_POST['lab_notes'] ?? [];

    $laborItems = [];
    for ($i = 0; $i < count($labRoles); $i++) {
        $roleName = trim((string)($labRoles[$i] ?? ''));
        $rate = max(0, sanitize_decimal($labRates[$i] ?? 0));
        if ($roleName === '' && $rate <= 0) {
            continue;
        }
        $laborItems[] = [
            'role_name' => $roleName ?: 'Tenaga Kerja Produksi',
            'worker_count' => max(1, (int)($labWorkers[$i] ?? 1)),
            'work_duration' => max(0.1, sanitize_decimal($labDurations[$i] ?? 1)),
            'duration_unit' => trim((string)($labDurUnits[$i] ?? 'Hari')) ?: 'Hari',
            'rate' => $rate,
            'notes' => trim((string)($labNotes[$i] ?? '')),
        ];
    }

    // Kumpulkan Overhead Pabrik
    $ovhNames = $_POST['ovh_name'] ?? [];
    $ovhCats = $_POST['ovh_category'] ?? [];
    $ovhAmounts = $_POST['ovh_amount'] ?? [];
    $ovhNotes = $_POST['ovh_notes'] ?? [];

    $overheadItems = [];
    for ($i = 0; $i < count($ovhNames); $i++) {
        $oName = trim((string)($ovhNames[$i] ?? ''));
        $oAmount = max(0, sanitize_decimal($ovhAmounts[$i] ?? 0));
        if ($oName === '' && $oAmount <= 0) {
            continue;
        }
        $overheadItems[] = [
            'overhead_name' => $oName ?: 'Biaya Overhead Lainnya',
            'category' => trim((string)($ovhCats[$i] ?? 'Operasional')) ?: 'Operasional',
            'amount' => $oAmount,
            'notes' => trim((string)($ovhNotes[$i] ?? '')),
        ];
    }

    if (empty($materialItems)) {
        set_flash('danger', 'Masukkan minimal 1 rincian bahan baku dengan jumlah > 0.');
        redirect(app_url('production_form.php' . ($postBatchId ? '?id=' . $postBatchId : '')));
    }

    // Hitung ulang di server secara akurat
    $calc = calculate_production_totals($materialItems, $laborItems, $overheadItems, $qtyProduced);
    $user = current_user();

    try {
        $pdo->beginTransaction();

        if ($postBatchId > 0) {
            $stmt = $pdo->prepare(
                'UPDATE production_batches
                 SET batch_code = ?, product_id = ?, production_period = ?, production_date = ?, quantity_produced = ?,
                     total_material_cost = ?, total_labor_cost = ?, total_overhead_cost = ?, total_production_cost = ?, hpp_per_unit = ?,
                     notes = ?, approval_status = ?, submitted_at = IF(? = "Menunggu Persetujuan", NOW(), submitted_at),
                     approved_by = NULL, approved_by_name = NULL, approved_at = NULL, approval_notes = NULL
                 WHERE id = ? AND deleted_at IS NULL'
            );
            $stmt->execute([
                $batchCode, $productId, $period, $prodDate, $qtyProduced,
                $calc['total_material_cost'], $calc['total_labor_cost'], $calc['total_overhead_cost'], $calc['total_production_cost'], $calc['hpp_per_unit'],
                $notes, $submitMode, $submitMode, $postBatchId
            ]);
            $savedBatchId = $postBatchId;

            $pdo->prepare('DELETE FROM production_materials WHERE batch_id = ?')->execute([$savedBatchId]);
            $pdo->prepare('DELETE FROM production_labor_costs WHERE batch_id = ?')->execute([$savedBatchId]);
            $pdo->prepare('DELETE FROM production_overhead_costs WHERE batch_id = ?')->execute([$savedBatchId]);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO production_batches
                 (batch_code, product_id, production_period, production_date, quantity_produced,
                  total_material_cost, total_labor_cost, total_overhead_cost, total_production_cost, hpp_per_unit,
                  notes, approval_status, submitted_at, created_by, created_by_name)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $batchCode, $productId, $period, $prodDate, $qtyProduced,
                $calc['total_material_cost'], $calc['total_labor_cost'], $calc['total_overhead_cost'], $calc['total_production_cost'], $calc['hpp_per_unit'],
                $notes, $submitMode, $submitMode === 'Menunggu Persetujuan' ? date('Y-m-d H:i:s') : null,
                $user['id'], $user['full_name']
            ]);
            $savedBatchId = (int)$pdo->lastInsertId();
        }

        // Insert rincian bahan
        $insMat = $pdo->prepare(
            'INSERT INTO production_materials (batch_id, raw_material_id, material_code, material_name, material_emoji, unit, qty_used, unit_price, subtotal)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($calc['materials'] as $m) {
            $insMat->execute([
                $savedBatchId, $m['raw_material_id'], $m['material_code'], $m['material_name'], $m['material_emoji'],
                $m['unit'], $m['qty_used'], $m['unit_price'], $m['subtotal']
            ]);
        }

        // Insert rincian tenaga kerja
        $insLab = $pdo->prepare(
            'INSERT INTO production_labor_costs (batch_id, role_name, worker_count, work_duration, duration_unit, rate, subtotal, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($calc['labors'] as $l) {
            $insLab->execute([
                $savedBatchId, $l['role_name'], $l['worker_count'], $l['work_duration'], $l['duration_unit'],
                $l['rate'], $l['subtotal'], $l['notes']
            ]);
        }

        // Insert rincian overhead
        $insOvh = $pdo->prepare(
            'INSERT INTO production_overhead_costs (batch_id, overhead_name, category, amount, notes)
             VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($calc['overheads'] as $o) {
            $insOvh->execute([$savedBatchId, $o['overhead_name'], $o['category'], $o['amount'], $o['notes']]);
        }

        if ($submitMode === 'Menunggu Persetujuan') {
            $pdo->prepare(
                'INSERT INTO approval_histories (batch_id, status, acted_by, acted_by_name, acted_by_role, notes, acted_at)
                 VALUES (?, "Menunggu Persetujuan", ?, ?, ?, ?, NOW())'
            )->execute([$savedBatchId, $user['id'], $user['full_name'], $user['role'], 'Mengajukan laporan biaya produksi untuk persetujuan Owner.']);
        }

        $pdo->commit();
        $actType = $postBatchId > 0 ? 'edit' : 'tambah';
        $desc = ($postBatchId > 0 ? 'Memperbarui' : 'Membuat') . " perhitungan produksi {$batchCode} ({$productRow['name']}) - Total " . rupiah($calc['total_production_cost']) . ", HPP " . rupiah($calc['hpp_per_unit']) . "/unit [{$submitMode}].";
        log_activity($pdo, $actType, 'produksi', $savedBatchId, $desc);

        set_flash('success', "Laporan biaya produksi {$batchCode} berhasil disimpan! HPP per unit: " . rupiah($calc['hpp_per_unit']));
        redirect(app_url('production_detail.php?id=' . $savedBatchId));
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ((int)($e->errorInfo[1] ?? 0) === 1062) {
            set_flash('danger', "Kode produksi {$batchCode} sudah digunakan. Gunakan kode lain.");
        } else {
            set_flash('danger', 'Gagal menyimpan perhitungan produksi: ' . $e->getMessage());
        }
        redirect(app_url('production_form.php' . ($postBatchId ? '?id=' . $postBatchId : '')));
    }
}

$defaultDate = $batch['production_date'] ?? date('Y-m-d');
$defaultPrefix = ($settings['batch_prefix'] ?? 'PRD-MMR') . '-' . date('Ym', strtotime($defaultDate));
$defaultCode = $batch['batch_code'] ?? generate_next_code($pdo, 'production_batches', 'batch_code', $defaultPrefix);
$defaultPeriod = $batch['production_period'] ?? ('Minggu ' . ceil((int)date('j') / 7) . ' ' . indo_date(date('Y-m-d')));
if (!$isEdit) {
    $monthNames = [1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];
    $defaultPeriod = 'Minggu ' . ceil((int)date('j') / 7) . ' ' . ($monthNames[(int)date('n')] ?? '') . ' ' . date('Y');
}

if (empty($existingMaterials)) {
    $existingMaterials = [['raw_material_id' => '', 'material_code' => '', 'material_name' => '', 'material_emoji' => '🥣', 'unit' => 'kg', 'qty_used' => 1, 'unit_price' => 0]];
}
if (empty($existingLabors)) {
    $existingLabors = [['role_name' => 'Tim Pengolahan & Adonan', 'worker_count' => 2, 'work_duration' => 1, 'duration_unit' => 'Hari', 'rate' => 85000, 'notes' => '']];
}
if (empty($existingOverheads)) {
    $existingOverheads = [
        ['overhead_name' => 'Gas LPG & Energi Masak', 'category' => 'Energi & Bahan Bakar', 'amount' => 75000, 'notes' => ''],
        ['overhead_name' => 'Listrik & Penyusutan Alat', 'category' => 'Listrik & Air', 'amount' => 50000, 'notes' => ''],
    ];
}

include __DIR__ . '/includes/layout_header.php';
?>

<form method="POST" id="productionCalcForm">
  <?= csrf_field() ?>
  <input type="hidden" name="batch_id" value="<?= (int)$editId ?>">

  <div class="row g-4">
    <!-- Kolom Kiri: Input Identitas, Bahan, Tenaga Kerja, Overhead -->
    <div class="col-xl-8 d-grid gap-4">

      <!-- 1. Identitas Produk & Periode -->
      <div class="mmr-card">
        <div class="mmr-card-header d-flex justify-content-between align-items-center">
          <h5 class="fw-bold text-primary mb-0">1. Identitas Produk &amp; Rencana Produksi</h5>
          <a href="<?= e(app_url('productions.php')) ?>" class="btn btn-sm btn-light border">Batal / Kembali</a>
        </div>
        <div class="p-4">
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Kode Batch Produksi</label>
              <input type="text" name="batch_code" class="form-control fw-bold text-primary" value="<?= e($defaultCode) ?>" required>
            </div>
            <div class="col-md-8">
              <label class="form-label">Pilih Produk Cemilan MIMORII <span class="text-danger">*</span></label>
              <select name="product_id" id="productSelect" class="form-select" required>
                <option value="">-- Pilih Produk Cemilan --</option>
                <?php foreach ($products as $p): ?>
                  <?php $selProd = ($batch['product_id'] ?? $preselectedProductId) == $p['id']; ?>
                  <option value="<?= (int)$p['id'] ?>"
                          data-unit="<?= e($p['unit']) ?>"
                          data-selling="<?= (float)$p['selling_price'] ?>"
                          <?= $selProd ? 'selected' : '' ?>>
                    <?= e($p['icon_emoji'] . ' ' . $p['name'] . ' (' . $p['unit'] . ') - Jual ' . rupiah($p['selling_price'])) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-md-5">
              <label class="form-label">Periode Produksi <span class="text-danger">*</span></label>
              <input type="text" name="production_period" class="form-control" value="<?= e($defaultPeriod) ?>" placeholder="Contoh: Minggu 3 Desember 2026" required>
            </div>
            <div class="col-md-3">
              <label class="form-label">Tanggal Produksi</label>
              <input type="date" name="production_date" class="form-control" value="<?= e($defaultDate) ?>" required>
            </div>
            <div class="col-md-4">
              <label class="form-label">Jumlah Output Dihasilkan <span class="text-danger">*</span></label>
              <div class="input-group">
                <input type="number" step="1" min="1" name="quantity_produced" id="qtyProducedInput" class="form-control fw-bold" value="<?= (float)($batch['quantity_produced'] ?? 100) ?>" required>
                <span class="input-group-text bg-light fw-semibold" id="productUnitAddon">Unit</span>
              </div>
            </div>

            <div class="col-12">
              <label class="form-label">Catatan Produksi</label>
              <textarea name="notes" class="form-control" rows="2" placeholder="Catatan batch, target pengiriman, atau keterangan tambahan..."><?= e($batch['notes'] ?? '') ?></textarea>
            </div>
          </div>
        </div>
      </div>

      <!-- 2. Biaya Bahan Baku Langsung -->
      <div class="mmr-card">
        <div class="mmr-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <h5 class="fw-bold text-primary mb-0">2. Rincian Penggunaan Bahan Baku Langsung</h5>
            <div class="small text-secondary">Pilih dari master bahan baku (harga &amp; satuan terisi otomatis) atau ketik bahan khusus.</div>
          </div>
          <button type="button" class="btn btn-sm btn-primary" onclick="addMaterialRow()">
            <i class="bi bi-plus-circle me-1"></i>Tambah Bahan
          </button>
        </div>
        <div class="table-responsive">
          <table class="table mmr-table align-middle" id="materialsTable">
            <thead>
              <tr>
                <th style="min-width:250px;">Pilih Bahan Baku</th>
                <th style="width:110px;">Satuan</th>
                <th style="width:120px;">Jumlah Pakai</th>
                <th style="width:145px;">Harga Satuan (Rp)</th>
                <th style="width:150px;" class="text-end">Subtotal</th>
                <th style="width:55px;"></th>
              </tr>
            </thead>
            <tbody id="materialsTbody">
              <?php foreach ($existingMaterials as $em): ?>
                <tr class="mat-row">
                  <td>
                    <select name="mat_raw_id[]" class="form-select mat-select" onchange="onSelectRawMaterial(this)">
                      <option value="">-- Pilih dari Master Bahan --</option>
                      <?php foreach ($rawMaterials as $rm): ?>
                        <option value="<?= (int)$rm['id'] ?>"
                                data-code="<?= e($rm['code']) ?>"
                                data-name="<?= e($rm['name']) ?>"
                                data-emoji="<?= e($rm['icon_emoji']) ?>"
                                data-unit="<?= e($rm['unit']) ?>"
                                data-price="<?= (float)$rm['unit_price'] ?>"
                                <?= (int)($em['raw_material_id'] ?? 0) === (int)$rm['id'] ? 'selected' : '' ?>>
                          <?= e($rm['icon_emoji'] . ' ' . $rm['name'] . ' (' . rupiah($rm['unit_price']) . '/' . $rm['unit'] . ')') ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="mat_code[]" class="mat-code" value="<?= e($em['material_code'] ?? '') ?>">
                    <input type="hidden" name="mat_emoji[]" class="mat-emoji" value="<?= e($em['material_emoji'] ?? '🥣') ?>">
                    <input type="text" name="mat_name[]" class="form-control form-control-sm mt-1 mat-name" value="<?= e($em['material_name'] ?? '') ?>" placeholder="Nama bahan (otomatis/manual)">
                  </td>
                  <td><input type="text" name="mat_unit[]" class="form-control mat-unit" value="<?= e($em['unit'] ?? 'kg') ?>"></td>
                  <td><input type="number" step="0.001" min="0" name="mat_qty[]" class="form-control text-end mat-qty" value="<?= (float)($em['qty_used'] ?? 1) ?>" oninput="recalcAll()"></td>
                  <td><input type="number" step="0.01" min="0" name="mat_price[]" class="form-control text-end mat-price" value="<?= (float)($em['unit_price'] ?? 0) ?>" oninput="recalcAll()"></td>
                  <td class="text-end fw-bold tabular-nums mat-subtotal">Rp 0</td>
                  <td class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeDynamicRow(this, 'materialsTbody', 'mat-row')"><i class="bi bi-trash3"></i></button>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- 3. Biaya Tenaga Kerja Langsung -->
      <div class="mmr-card">
        <div class="mmr-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <h5 class="fw-bold text-primary mb-0">3. Biaya Tenaga Kerja Langsung</h5>
            <div class="small text-secondary">Rumus otomatis: Jumlah Pekerja &times; Durasi Kerja &times; Tarif Upah.</div>
          </div>
          <button type="button" class="btn btn-sm btn-primary" onclick="addLaborRow()">
            <i class="bi bi-plus-circle me-1"></i>Tambah Tenaga Kerja
          </button>
        </div>
        <div class="table-responsive">
          <table class="table mmr-table align-middle" id="laborTable">
            <thead>
              <tr>
                <th style="min-width:210px;">Bagian / Pekerjaan</th>
                <th style="width:95px;">Pekerja</th>
                <th style="width:95px;">Durasi</th>
                <th style="width:105px;">Satuan</th>
                <th style="width:140px;">Tarif (Rp)</th>
                <th style="width:145px;" class="text-end">Subtotal</th>
                <th style="width:55px;"></th>
              </tr>
            </thead>
            <tbody id="laborTbody">
              <?php foreach ($existingLabors as $el): ?>
                <tr class="lab-row">
                  <td>
                    <input type="text" name="lab_role[]" class="form-control" value="<?= e($el['role_name']) ?>" placeholder="Contoh: Juru Goreng / Packing">
                    <input type="text" name="lab_notes[]" class="form-control form-control-sm mt-1" value="<?= e($el['notes'] ?? '') ?>" placeholder="Keterangan (opsional)">
                  </td>
                  <td><input type="number" min="1" step="1" name="lab_workers[]" class="form-control text-end lab-workers" value="<?= (int)$el['worker_count'] ?>" oninput="recalcAll()"></td>
                  <td><input type="number" min="0.1" step="0.5" name="lab_duration[]" class="form-control text-end lab-duration" value="<?= (float)$el['work_duration'] ?>" oninput="recalcAll()"></td>
                  <td>
                    <select name="lab_dur_unit[]" class="form-select">
                      <?php foreach (['Hari', 'Jam', 'Shift', 'Batch'] as $du): ?>
                        <option value="<?= $du ?>" <?= ($el['duration_unit'] ?? 'Hari') === $du ? 'selected' : '' ?>><?= $du ?></option>
                      <?php endforeach; ?>
                    </select>
                  </td>
                  <td><input type="number" min="0" step="100" name="lab_rate[]" class="form-control text-end lab-rate" value="<?= (float)$el['rate'] ?>" oninput="recalcAll()"></td>
                  <td class="text-end fw-bold tabular-nums lab-subtotal">Rp 0</td>
                  <td class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeDynamicRow(this, 'laborTbody', 'lab-row')"><i class="bi bi-trash3"></i></button>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- 4. Biaya Overhead Pabrik -->
      <div class="mmr-card">
        <div class="mmr-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <h5 class="fw-bold text-primary mb-0">4. Biaya Overhead Produksi (Pabrik)</h5>
            <div class="small text-secondary">Gas LPG, listrik oven/sealer, penyusutan alat, kebersihan dapur, dll.</div>
          </div>
          <button type="button" class="btn btn-sm btn-primary" onclick="addOverheadRow()">
            <i class="bi bi-plus-circle me-1"></i>Tambah Overhead
          </button>
        </div>
        <div class="table-responsive">
          <table class="table mmr-table align-middle" id="overheadTable">
            <thead>
              <tr>
                <th style="min-width:240px;">Komponen Overhead</th>
                <th style="width:185px;">Kategori</th>
                <th style="width:160px;">Nominal Biaya (Rp)</th>
                <th style="min-width:170px;">Catatan</th>
                <th style="width:55px;"></th>
              </tr>
            </thead>
            <tbody id="overheadTbody">
              <?php foreach ($existingOverheads as $eo): ?>
                <tr class="ovh-row">
                  <td><input type="text" name="ovh_name[]" class="form-control" value="<?= e($eo['overhead_name']) ?>" placeholder="Misal: Gas LPG 12 Kg"></td>
                  <td>
                    <select name="ovh_category[]" class="form-select">
                      <?php foreach (['Energi & Bahan Bakar', 'Listrik & Air', 'Pemeliharaan', 'Perlengkapan', 'Operasional'] as $oc): ?>
                        <option value="<?= $oc ?>" <?= ($eo['category'] ?? '') === $oc ? 'selected' : '' ?>><?= $oc ?></option>
                      <?php endforeach; ?>
                    </select>
                  </td>
                  <td><input type="number" min="0" step="100" name="ovh_amount[]" class="form-control text-end ovh-amount" value="<?= (float)$eo['amount'] ?>" oninput="recalcAll()"></td>
                  <td><input type="text" name="ovh_notes[]" class="form-control" value="<?= e($eo['notes'] ?? '') ?>" placeholder="Opsional"></td>
                  <td class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeDynamicRow(this, 'overheadTbody', 'ovh-row')"><i class="bi bi-trash3"></i></button>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

    </div>

    <!-- Kolom Kanan: Ringkasan Kalkulasi HPP Otomatis -->
    <div class="col-xl-4">
      <div class="mmr-card sticky-top" style="top: 86px;">
        <div class="mmr-card-header bg-primary text-white rounded-top-4" style="background: linear-gradient(135deg, #1d4ed8, #2563eb) !important;">
          <h5 class="fw-bold mb-0"><i class="bi bi-calculator me-2"></i>Ringkasan Kalkulasi HPP</h5>
          <div class="small text-white-50">Terhitung otomatis secara real-time</div>
        </div>
        <div class="p-4">
          <div class="d-grid gap-3 mb-4">
            <div class="d-flex justify-content-between align-items-center pb-2 border-bottom">
              <span class="text-secondary">🥣 Bahan Baku Langsung</span>
              <strong class="tabular-nums fs-6" id="sumMaterialDisplay">Rp 0</strong>
            </div>
            <div class="d-flex justify-content-between align-items-center pb-2 border-bottom">
              <span class="text-secondary">👷 Tenaga Kerja Langsung</span>
              <strong class="tabular-nums fs-6" id="sumLaborDisplay">Rp 0</strong>
            </div>
            <div class="d-flex justify-content-between align-items-center pb-2 border-bottom">
              <span class="text-secondary">⚡ Overhead Pabrik</span>
              <strong class="tabular-nums fs-6" id="sumOverheadDisplay">Rp 0</strong>
            </div>
            <div class="p-3 rounded-3 bg-primary-subtle border border-primary-subtle">
              <div class="small fw-semibold text-primary">Total Biaya Produksi</div>
              <div class="fs-4 fw-800 text-primary tabular-nums" id="sumTotalDisplay">Rp 0</div>
            </div>
            <div class="p-3 rounded-3 text-white" style="background: linear-gradient(135deg, #1e3a8a, #2563eb);">
              <div class="small text-white-50">Harga Pokok Produksi (HPP) per Unit</div>
              <div class="fs-2 fw-800 tabular-nums" id="hppPerUnitDisplay">Rp 0</div>
              <div class="small text-white-50 mt-1" id="marginPreviewDisplay">Estimasi margin akan tampil saat produk dipilih</div>
            </div>
          </div>

          <div class="d-grid gap-2">
            <button type="submit" name="submit_mode" value="submit" class="btn btn-primary btn-lg py-3 fw-bold shadow-sm">
              <i class="bi bi-send-check me-2"></i>Simpan &amp; Ajukan Persetujuan Owner
            </button>
            <button type="submit" name="submit_mode" value="draft" class="btn btn-outline-primary py-2">
              <i class="bi bi-file-earmark me-1"></i>Simpan Sebagai Draft
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</form>

<?php
$extraScripts = '<script>
const masterMaterialsData = ' . json_encode($rawMaterials) . ';

function buildMaterialOptionsHtml() {
  let html = "<option value=\\"\\">-- Pilih dari Master Bahan --</option>";
  masterMaterialsData.forEach(rm => {
    html += `<option value="${rm.id}" data-code="${escapeHtmlJS(rm.code)}" data-name="${escapeHtmlJS(rm.name)}" data-emoji="${escapeHtmlJS(rm.icon_emoji)}" data-unit="${escapeHtmlJS(rm.unit)}" data-price="${rm.unit_price}">${escapeHtmlJS(rm.icon_emoji + " " + rm.name + " (" + formatRupiahJS(rm.unit_price) + "/" + rm.unit + ")")}</option>`;
  });
  return html;
}

function onSelectRawMaterial(sel) {
  const opt = sel.options[sel.selectedIndex];
  const tr = sel.closest("tr");
  if (!opt || !opt.value) return;
  tr.querySelector(".mat-code").value = opt.getAttribute("data-code") || "";
  tr.querySelector(".mat-emoji").value = opt.getAttribute("data-emoji") || "🥣";
  tr.querySelector(".mat-name").value = opt.getAttribute("data-name") || "";
  tr.querySelector(".mat-unit").value = opt.getAttribute("data-unit") || "kg";
  tr.querySelector(".mat-price").value = opt.getAttribute("data-price") || 0;
  recalcAll();
}

function addMaterialRow() {
  const tbody = document.getElementById("materialsTbody");
  const tr = document.createElement("tr");
  tr.className = "mat-row";
  tr.innerHTML = `
    <td>
      <select name="mat_raw_id[]" class="form-select mat-select" onchange="onSelectRawMaterial(this)">${buildMaterialOptionsHtml()}</select>
      <input type="hidden" name="mat_code[]" class="mat-code" value="">
      <input type="hidden" name="mat_emoji[]" class="mat-emoji" value="🥣">
      <input type="text" name="mat_name[]" class="form-control form-control-sm mt-1 mat-name" placeholder="Nama bahan (otomatis/manual)">
    </td>
    <td><input type="text" name="mat_unit[]" class="form-control mat-unit" value="kg"></td>
    <td><input type="number" step="0.001" min="0" name="mat_qty[]" class="form-control text-end mat-qty" value="1" oninput="recalcAll()"></td>
    <td><input type="number" step="0.01" min="0" name="mat_price[]" class="form-control text-end mat-price" value="0" oninput="recalcAll()"></td>
    <td class="text-end fw-bold tabular-nums mat-subtotal">Rp 0</td>
    <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeDynamicRow(this, \'materialsTbody\', \'mat-row\')"><i class="bi bi-trash3"></i></button></td>
  `;
  tbody.appendChild(tr);
  recalcAll();
}

function addLaborRow() {
  const tbody = document.getElementById("laborTbody");
  const tr = document.createElement("tr");
  tr.className = "lab-row";
  tr.innerHTML = `
    <td>
      <input type="text" name="lab_role[]" class="form-control" placeholder="Contoh: Tim Pengemasan">
      <input type="text" name="lab_notes[]" class="form-control form-control-sm mt-1" placeholder="Keterangan (opsional)">
    </td>
    <td><input type="number" min="1" step="1" name="lab_workers[]" class="form-control text-end lab-workers" value="1" oninput="recalcAll()"></td>
    <td><input type="number" min="0.1" step="0.5" name="lab_duration[]" class="form-control text-end lab-duration" value="1" oninput="recalcAll()"></td>
    <td>
      <select name="lab_dur_unit[]" class="form-select">
        <option value="Hari" selected>Hari</option>
        <option value="Jam">Jam</option>
        <option value="Shift">Shift</option>
        <option value="Batch">Batch</option>
      </select>
    </td>
    <td><input type="number" min="0" step="100" name="lab_rate[]" class="form-control text-end lab-rate" value="80000" oninput="recalcAll()"></td>
    <td class="text-end fw-bold tabular-nums lab-subtotal">Rp 0</td>
    <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeDynamicRow(this, \'laborTbody\', \'lab-row\')"><i class="bi bi-trash3"></i></button></td>
  `;
  tbody.appendChild(tr);
  recalcAll();
}

function addOverheadRow() {
  const tbody = document.getElementById("overheadTbody");
  const tr = document.createElement("tr");
  tr.className = "ovh-row";
  tr.innerHTML = `
    <td><input type="text" name="ovh_name[]" class="form-control" placeholder="Misal: Biaya Listrik / Gas"></td>
    <td>
      <select name="ovh_category[]" class="form-select">
        <option value="Energi & Bahan Bakar">Energi & Bahan Bakar</option>
        <option value="Listrik & Air">Listrik & Air</option>
        <option value="Pemeliharaan">Pemeliharaan</option>
        <option value="Perlengkapan">Perlengkapan</option>
        <option value="Operasional">Operasional</option>
      </select>
    </td>
    <td><input type="number" min="0" step="100" name="ovh_amount[]" class="form-control text-end ovh-amount" value="0" oninput="recalcAll()"></td>
    <td><input type="text" name="ovh_notes[]" class="form-control" placeholder="Opsional"></td>
    <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeDynamicRow(this, \'overheadTbody\', \'ovh-row\')"><i class="bi bi-trash3"></i></button></td>
  `;
  tbody.appendChild(tr);
  recalcAll();
}

function removeDynamicRow(btn, tbodyId, rowClass) {
  const tbody = document.getElementById(tbodyId);
  if (tbody.querySelectorAll("." + rowClass).length <= 1) {
    alert("Minimal harus terdapat 1 baris pada bagian ini.");
    return;
  }
  btn.closest("tr").remove();
  recalcAll();
}

function recalcAll() {
  let sumMat = 0;
  document.querySelectorAll("#materialsTbody .mat-row").forEach(tr => {
    const qty = parseFloat(tr.querySelector(".mat-qty").value) || 0;
    const price = parseFloat(tr.querySelector(".mat-price").value) || 0;
    const sub = qty * price;
    sumMat += sub;
    tr.querySelector(".mat-subtotal").textContent = formatRupiahJS(sub);
  });

  let sumLab = 0;
  document.querySelectorAll("#laborTbody .lab-row").forEach(tr => {
    const w = parseFloat(tr.querySelector(".lab-workers").value) || 0;
    const d = parseFloat(tr.querySelector(".lab-duration").value) || 0;
    const r = parseFloat(tr.querySelector(".lab-rate").value) || 0;
    const sub = w * d * r;
    sumLab += sub;
    tr.querySelector(".lab-subtotal").textContent = formatRupiahJS(sub);
  });

  let sumOvh = 0;
  document.querySelectorAll("#overheadTbody .ovh-row").forEach(tr => {
    const amt = parseFloat(tr.querySelector(".ovh-amount").value) || 0;
    sumOvh += amt;
  });

  const totalProd = sumMat + sumLab + sumOvh;
  const qtyProd = Math.max(1, parseFloat(document.getElementById("qtyProducedInput").value) || 1);
  const hpp = totalProd / qtyProd;

  document.getElementById("sumMaterialDisplay").textContent = formatRupiahJS(sumMat);
  document.getElementById("sumLaborDisplay").textContent = formatRupiahJS(sumLab);
  document.getElementById("sumOverheadDisplay").textContent = formatRupiahJS(sumOvh);
  document.getElementById("sumTotalDisplay").textContent = formatRupiahJS(totalProd);
  document.getElementById("hppPerUnitDisplay").textContent = formatRupiahJS(hpp);

  const prodSel = document.getElementById("productSelect");
  const opt = prodSel.options[prodSel.selectedIndex];
  if (opt && opt.value) {
    document.getElementById("productUnitAddon").textContent = opt.getAttribute("data-unit") || "Unit";
    const sellPrice = parseFloat(opt.getAttribute("data-selling")) || 0;
    if (sellPrice > 0) {
      const profit = sellPrice - hpp;
      const pct = ((profit / sellPrice) * 100).toFixed(1);
      document.getElementById("marginPreviewDisplay").textContent = `Harga jual ${formatRupiahJS(sellPrice)} • Laba kotor ${formatRupiahJS(profit)} (${pct}%)`;
    }
  }
}

document.getElementById("productSelect").addEventListener("change", recalcAll);
document.getElementById("qtyProducedInput").addEventListener("input", recalcAll);
document.addEventListener("DOMContentLoaded", recalcAll);
</script>';

include __DIR__ . '/includes/layout_footer.php';
?>
