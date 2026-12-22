<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/lib/SimpleXlsxReader.php';

require_login();
$pdo = db();
$settings = get_app_settings();
$pageTitle = 'Data Bahan Baku';
$canEdit = has_role(['admin', 'staff']);

// Handle POST Actions (Tambah, Edit, Soft Delete, Import Excel)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!$canEdit) {
        set_flash('danger', 'Anda tidak memiliki izin untuk mengubah data bahan baku.');
        redirect(app_url('materials.php'));
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $name = trim($_POST['name'] ?? '');
        $category = trim($_POST['category'] ?? 'Bahan Utama');
        $unit = trim($_POST['unit'] ?? 'kg');
        $unitPrice = max(0, sanitize_decimal($_POST['unit_price'] ?? 0));
        $stockQty = max(0, sanitize_decimal($_POST['stock_qty'] ?? 0));
        $minStock = max(0, sanitize_decimal($_POST['min_stock'] ?? 0));
        $iconEmoji = trim($_POST['icon_emoji'] ?? '🥣') ?: '🥣';
        $supplier = trim($_POST['supplier'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        if ($name === '') {
            set_flash('danger', 'Nama bahan baku wajib diisi.');
            redirect(app_url('materials.php'));
        }
        if ($code === '') {
            $code = generate_next_code($pdo, 'raw_materials', 'code', $settings['material_prefix'] ?? 'BHN');
        }

        try {
            if ($action === 'create') {
                $stmt = $pdo->prepare(
                    'INSERT INTO raw_materials (code, name, category, unit, unit_price, stock_qty, min_stock, icon_emoji, supplier, notes, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $code, $name, $category, $unit, $unitPrice, $stockQty, $minStock, $iconEmoji, $supplier, $notes,
                    current_user()['id']
                ]);
                $newId = (int)$pdo->lastInsertId();
                log_activity($pdo, 'tambah', 'bahan_baku', $newId, "Menambahkan bahan baku {$code} - {$name} (" . rupiah($unitPrice) . "/{$unit}).");
                set_flash('success', "Bahan baku {$name} berhasil ditambahkan.");
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE raw_materials
                     SET code = ?, name = ?, category = ?, unit = ?, unit_price = ?, stock_qty = ?, min_stock = ?, icon_emoji = ?, supplier = ?, notes = ?
                     WHERE id = ? AND deleted_at IS NULL'
                );
                $stmt->execute([$code, $name, $category, $unit, $unitPrice, $stockQty, $minStock, $iconEmoji, $supplier, $notes, $id]);
                log_activity($pdo, 'edit', 'bahan_baku', $id, "Memperbarui bahan baku {$code} - {$name} (" . rupiah($unitPrice) . "/{$unit}).");
                set_flash('success', "Data bahan baku {$name} berhasil diperbarui.");
            }
        } catch (PDOException $e) {
            if ((int)$e->errorInfo[1] === 1062) {
                set_flash('danger', "Kode bahan baku {$code} sudah digunakan. Silakan pakai kode lain.");
            } else {
                set_flash('danger', 'Gagal menyimpan bahan baku: ' . $e->getMessage());
            }
        }
        redirect(app_url('materials.php'));
    }

    if ($action === 'soft_delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT code, name FROM raw_materials WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if ($row && soft_delete_record($pdo, 'raw_materials', $id, 'bahan_baku', "bahan baku {$row['code']} - {$row['name']}")) {
            set_flash('success', "Bahan baku {$row['name']} dipindahkan ke Riwayat Penghapusan (Soft Delete).");
        } else {
            set_flash('warning', 'Data bahan baku tidak ditemukan atau sudah dihapus.');
        }
        redirect(app_url('materials.php'));
    }

    if ($action === 'import_excel') {
        if (empty($_FILES['import_file']['tmp_name']) || (int)$_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
            set_flash('danger', 'Pilih file Excel (.xlsx / .xls / .csv) yang valid untuk diimport.');
            redirect(app_url('materials.php'));
        }

        try {
            $rows = SimpleXlsxReader::parseFile($_FILES['import_file']['tmp_name'], $_FILES['import_file']['name'] ?? '');
            if (count($rows) < 2) {
                throw new RuntimeException('File tidak memiliki baris data (minimal header + 1 baris data).');
            }

            // Cari baris header (mengandung kata "nama" atau "kode")
            $headerIdx = 0;
            foreach ($rows as $idx => $r) {
                $joined = strtolower(implode(' ', $r));
                if (strpos($joined, 'nama') !== false || strpos($joined, 'kode') !== false) {
                    $headerIdx = $idx;
                    break;
                }
            }

            $headers = array_map(function ($h) {
                return strtolower(trim((string)$h));
            }, $rows[$headerIdx]);

            $findCol = function ($keywords) use ($headers) {
                foreach ($headers as $ci => $h) {
                    foreach ($keywords as $kw) {
                        if (strpos($h, $kw) !== false) {
                            return $ci;
                        }
                    }
                }
                return -1;
            };

            $colCode = $findCol(['kode', 'code']);
            $colName = $findCol(['nama', 'name']);
            $colCat = $findCol(['kategori', 'category']);
            $colUnit = $findCol(['satuan', 'unit']);
            $colPrice = $findCol(['harga', 'price']);
            $colStock = $findCol(['stok', 'stock']);
            $colMin = $findCol(['min']);
            $colEmoji = $findCol(['ikon', 'emoji']);
            $colSupplier = $findCol(['supplier', 'pemasok']);
            $colNotes = $findCol(['catatan', 'keterangan', 'notes']);

            if ($colName === -1) {
                throw new RuntimeException('Kolom "Nama Bahan" tidak ditemukan. Gunakan template import resmi MIMORII.');
            }

            $inserted = 0;
            $updated = 0;
            $pdo->beginTransaction();

            for ($i = $headerIdx + 1; $i < count($rows); $i++) {
                $r = $rows[$i];
                $name = trim((string)($r[$colName] ?? ''));
                if ($name === '') {
                    continue;
                }
                $code = $colCode >= 0 ? strtoupper(trim((string)($r[$colCode] ?? ''))) : '';
                if ($code === '') {
                    $code = generate_next_code($pdo, 'raw_materials', 'code', $settings['material_prefix'] ?? 'BHN');
                }
                $cat = $colCat >= 0 ? (trim((string)($r[$colCat] ?? '')) ?: 'Bahan Utama') : 'Bahan Utama';
                $unit = $colUnit >= 0 ? (trim((string)($r[$colUnit] ?? '')) ?: 'kg') : 'kg';
                $price = $colPrice >= 0 ? max(0, sanitize_decimal($r[$colPrice] ?? 0)) : 0;
                $stock = $colStock >= 0 ? max(0, sanitize_decimal($r[$colStock] ?? 0)) : 0;
                $minStock = $colMin >= 0 ? max(0, sanitize_decimal($r[$colMin] ?? 0)) : 0;
                $emoji = $colEmoji >= 0 ? (trim((string)($r[$colEmoji] ?? '')) ?: '🥣') : '🥣';
                $supplier = $colSupplier >= 0 ? trim((string)($r[$colSupplier] ?? '')) : '';
                $notes = $colNotes >= 0 ? trim((string)($r[$colNotes] ?? '')) : '';

                // Cek apakah kode sudah ada
                $chk = $pdo->prepare('SELECT id FROM raw_materials WHERE code = ? LIMIT 1');
                $chk->execute([$code]);
                $existId = $chk->fetchColumn();

                if ($existId) {
                    $upd = $pdo->prepare(
                        'UPDATE raw_materials
                         SET name = ?, category = ?, unit = ?, unit_price = ?, stock_qty = ?, min_stock = ?, icon_emoji = ?, supplier = ?, notes = ?, deleted_at = NULL, deleted_by = NULL, deleted_by_name = NULL
                         WHERE id = ?'
                    );
                    $upd->execute([$name, $cat, $unit, $price, $stock, $minStock, $emoji, $supplier, $notes, $existId]);
                    $updated++;
                } else {
                    $ins = $pdo->prepare(
                        'INSERT INTO raw_materials (code, name, category, unit, unit_price, stock_qty, min_stock, icon_emoji, supplier, notes, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->execute([$code, $name, $cat, $unit, $price, $stock, $minStock, $emoji, $supplier, $notes, current_user()['id']]);
                    $inserted++;
                }
            }

            $pdo->commit();
            log_activity($pdo, 'tambah', 'bahan_baku', null, "Import Excel bahan baku: {$inserted} data baru, {$updated} data diperbarui.");
            set_flash('success', "Import berhasil! {$inserted} bahan baku ditambahkan dan {$updated} diperbarui.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Gagal mengimport file: ' . $e->getMessage());
        }
        redirect(app_url('materials.php'));
    }
}

// Pencarian & Filter
$search = trim($_GET['q'] ?? '');
$catFilter = trim($_GET['category'] ?? '');
$sql = 'SELECT * FROM raw_materials WHERE deleted_at IS NULL';
$params = [];
if ($search !== '') {
    $sql .= ' AND (name LIKE ? OR code LIKE ? OR supplier LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($catFilter !== '') {
    $sql .= ' AND category = ?';
    $params[] = $catFilter;
}
$sql .= ' ORDER BY code ASC, id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$materials = $stmt->fetchAll();

$nextCode = generate_next_code($pdo, 'raw_materials', 'code', $settings['material_prefix'] ?? 'BHN');
$totalStockValue = 0;
$lowStockCount = 0;
foreach ($materials as $m) {
    $totalStockValue += ((float)$m['stock_qty'] * (float)$m['unit_price']);
    if ((float)$m['stock_qty'] <= (float)$m['min_stock']) {
        $lowStockCount++;
    }
}

include __DIR__ . '/includes/layout_header.php';
?>

<!-- Ringkasan & Toolbar -->
<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="mmr-kpi-card">
      <div class="d-flex justify-content-between align-items-center">
        <div>
          <div class="mmr-kpi-label">Total Jenis Bahan</div>
          <div class="mmr-kpi-value text-primary"><?= count($materials) ?> <span class="fs-6 text-secondary fw-normal">Item</span></div>
        </div>
        <div class="mmr-kpi-icon">🥣</div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="mmr-kpi-card">
      <div class="d-flex justify-content-between align-items-center">
        <div>
          <div class="mmr-kpi-label">Estimasi Nilai Persediaan</div>
          <div class="mmr-kpi-value text-dark"><?= e(rupiah($totalStockValue)) ?></div>
        </div>
        <div class="mmr-kpi-icon"><i class="bi bi-wallet2"></i></div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="mmr-kpi-card">
      <div class="d-flex justify-content-between align-items-center">
        <div>
          <div class="mmr-kpi-label">Perlu Restock</div>
          <div class="mmr-kpi-value <?= $lowStockCount > 0 ? 'text-danger' : 'text-success' ?>"><?= $lowStockCount ?> <span class="fs-6 text-secondary fw-normal">Item</span></div>
        </div>
        <div class="mmr-kpi-icon"><i class="bi bi-exclamation-triangle"></i></div>
      </div>
    </div>
  </div>
</div>

<!-- Toolbar Pencarian, Export, Import, Tambah -->
<div class="mmr-card p-3 p-md-4 mb-4">
  <div class="row g-3 align-items-center">
    <div class="col-lg-6">
      <form method="GET" class="row g-2">
        <div class="col-sm-6">
          <div class="input-group">
            <span class="input-group-text bg-white text-primary"><i class="bi bi-search"></i></span>
            <input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Cari kode, nama, supplier...">
          </div>
        </div>
        <div class="col-sm-4">
          <select name="category" class="form-select" onchange="this.form.submit()">
            <option value="">Semua Kategori</option>
            <?php foreach (material_categories() as $cat): ?>
              <option value="<?= e($cat) ?>" <?= $catFilter === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-2 d-grid">
          <button type="submit" class="btn btn-outline-primary">Cari</button>
        </div>
      </form>
    </div>

    <div class="col-lg-6 d-flex flex-wrap justify-content-lg-end gap-2">
      <div class="btn-group">
        <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown">
          <i class="bi bi-download me-1"></i>Export
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3">
          <li><a class="dropdown-item py-2" href="<?= e(app_url('export.php?type=materials&format=xlsx')) ?>"><i class="bi bi-file-earmark-excel text-success me-2"></i>Export Excel (.xlsx)</a></li>
          <li><a class="dropdown-item py-2" href="<?= e(app_url('export.php?type=materials&format=xls')) ?>"><i class="bi bi-file-earmark-spreadsheet text-success me-2"></i>Export Excel (.xls)</a></li>
          <li><a class="dropdown-item py-2" href="<?= e(app_url('export.php?type=materials&format=pdf')) ?>"><i class="bi bi-file-earmark-pdf text-danger me-2"></i>Export PDF (.pdf)</a></li>
        </ul>
      </div>

      <?php if ($canEdit): ?>
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#importMaterialModal">
          <i class="bi bi-upload me-1"></i>Import Excel
        </button>
        <a href="<?= e(app_url('materials_bulk.php')) ?>" class="btn btn-outline-primary">
          <i class="bi bi-table me-1"></i>Bulk Input
        </a>
        <button type="button" class="btn btn-primary" onclick="openAddMaterialModal()">
          <i class="bi bi-plus-circle me-1"></i>Tambah Bahan
        </button>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Tabel Data Bahan Baku -->
<div class="mmr-card">
  <div class="table-responsive">
    <table class="table mmr-table align-middle">
      <thead>
        <tr>
          <th>Bahan Baku</th>
          <th>Kategori</th>
          <th class="text-end">Harga Satuan</th>
          <th class="text-end">Stok Tersedia</th>
          <th>Supplier</th>
          <?php if ($canEdit): ?>
            <th class="text-end">Aksi</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($materials)): ?>
          <tr>
            <td colspan="<?= $canEdit ? 6 : 5 ?>" class="text-center py-5 text-secondary">
              Tidak ada data bahan baku yang sesuai pencarian.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($materials as $m): ?>
            <?php $isLow = (float)$m['stock_qty'] <= (float)$m['min_stock']; ?>
            <tr>
              <td>
                <div class="d-flex align-items-center gap-3">
                  <div class="mmr-emoji-avatar"><?= e($m['icon_emoji']) ?></div>
                  <div>
                    <div class="fw-bold text-dark"><?= e($m['name']) ?></div>
                    <div class="small text-secondary">
                      <span class="badge bg-primary-subtle text-primary me-1"><?= e($m['code']) ?></span>
                      Satuan: <strong><?= e($m['unit']) ?></strong>
                    </div>
                  </div>
                </div>
              </td>
              <td><span class="badge bg-light text-dark border px-3 py-2"><?= e($m['category']) ?></span></td>
              <td class="text-end tabular-nums fw-bold text-primary"><?= e(rupiah($m['unit_price'])) ?> <span class="small text-muted fw-normal">/ <?= e($m['unit']) ?></span></td>
              <td class="text-end tabular-nums">
                <span class="fw-bold <?= $isLow ? 'text-danger' : 'text-dark' ?>"><?= format_number($m['stock_qty']) ?> <?= e($m['unit']) ?></span>
                <?php if ($isLow): ?>
                  <div class="small text-danger fw-semibold">⚠️ Min <?= format_number($m['min_stock']) ?></div>
                <?php else: ?>
                  <div class="small text-secondary">Min <?= format_number($m['min_stock']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <div class="fw-medium"><?= e($m['supplier'] ?: '-') ?></div>
                <?php if (!empty($m['notes'])): ?>
                  <div class="small text-muted text-truncate" style="max-width:200px;" title="<?= e($m['notes']) ?>"><?= e($m['notes']) ?></div>
                <?php endif; ?>
              </td>
              <?php if ($canEdit): ?>
                <td class="text-end text-nowrap">
                  <button type="button" class="btn btn-sm btn-outline-primary me-1"
                    onclick='openEditMaterialModal(<?= json_encode($m, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                    <i class="bi bi-pencil-square me-1"></i>Edit
                  </button>
                  <button type="button" class="btn btn-sm btn-outline-danger"
                    data-bs-toggle="modal" data-bs-target="#confirmSoftDeleteModal"
                    data-id="<?= (int)$m['id'] ?>"
                    data-name="<?= e($m['icon_emoji'] . ' ' . $m['name'] . ' (' . $m['code'] . ')') ?>">
                    <i class="bi bi-trash3"></i>
                  </button>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($canEdit): ?>
<!-- Modal Tambah / Edit Bahan Baku -->
<div class="modal fade" id="materialFormModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content border-0 shadow rounded-4">
      <div class="modal-header bg-primary text-white rounded-top-4">
        <h5 class="modal-title fw-bold" id="materialModalTitle">🥣 Tambah Bahan Baku Baru</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST" id="materialForm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" id="matAction" value="create">
        <input type="hidden" name="id" id="matId" value="">
        <div class="modal-body p-4">
          <div class="row g-3">
            <!-- Picker Ikon Emoji -->
            <div class="col-12 emoji-picker-wrapper">
              <label class="form-label">Pilih Ikon / Ilustrasi Bahan Baku</label>
              <div class="d-flex align-items-center gap-3 mb-2">
                <div class="mmr-emoji-avatar lg emoji-preview-box" id="matEmojiPreview">🥣</div>
                <input type="hidden" name="icon_emoji" id="matEmojiInput" class="emoji-target-input" value="🥣">
                <div class="small text-secondary">Klik salah satu ikon di bawah agar bahan baku mudah dikenali di tabel dan laporan.</div>
              </div>
              <div class="emoji-picker-grid">
                <?php foreach (emoji_presets_materials() as $em => $label): ?>
                  <button type="button" class="emoji-choice-btn <?= $em === '🥣' ? 'selected' : '' ?>" data-emoji="<?= e($em) ?>" title="<?= e($label) ?>"><?= e($em) ?></button>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="col-md-4">
              <label class="form-label">Kode Bahan</label>
              <input type="text" name="code" id="matCode" class="form-control" value="<?= e($nextCode) ?>" required>
            </div>
            <div class="col-md-8">
              <label class="form-label">Nama Bahan Baku <span class="text-danger">*</span></label>
              <input type="text" name="name" id="matName" class="form-control" placeholder="Misal: Tepung Terigu Segitiga" required>
            </div>

            <div class="col-md-4">
              <label class="form-label">Kategori</label>
              <select name="category" id="matCategory" class="form-select">
                <?php foreach (material_categories() as $cat): ?>
                  <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Satuan</label>
              <select name="unit" id="matUnit" class="form-select">
                <?php foreach (material_units() as $u): ?>
                  <option value="<?= e($u) ?>"><?= e($u) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Harga per Satuan (Rp) <span class="text-danger">*</span></label>
              <input type="number" step="0.01" min="0" name="unit_price" id="matPrice" class="form-control" placeholder="15000" required>
            </div>

            <div class="col-md-4">
              <label class="form-label">Stok Saat Ini</label>
              <input type="number" step="0.01" min="0" name="stock_qty" id="matStock" class="form-control" value="0">
            </div>
            <div class="col-md-4">
              <label class="form-label">Batas Minimum Stok</label>
              <input type="number" step="0.01" min="0" name="min_stock" id="matMinStock" class="form-control" value="5">
            </div>
            <div class="col-md-4">
              <label class="form-label">Supplier / Pemasok</label>
              <input type="text" name="supplier" id="matSupplier" class="form-control" placeholder="Nama toko/pemasok">
            </div>

            <div class="col-12">
              <label class="form-label">Catatan Tambahan</label>
              <textarea name="notes" id="matNotes" class="form-control" rows="2" placeholder="Keterangan kualitas atau kegunaan bahan..."></textarea>
            </div>
          </div>
        </div>
        <div class="modal-footer border-0 bg-light rounded-bottom-4">
          <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i>Simpan Bahan Baku</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Import Excel Bahan Baku -->
<div class="modal fade" id="importMaterialModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow rounded-4">
      <div class="modal-header bg-primary text-white rounded-top-4">
        <h5 class="modal-title fw-bold"><i class="bi bi-file-earmark-arrow-up me-2"></i>Import Bahan Baku (Excel)</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="import_excel">
        <div class="modal-body p-4">
          <div class="alert alert-primary bg-primary-subtle border-0 rounded-3 mb-3">
            <div class="fw-bold mb-1">Panduan Singkat Import:</div>
            <ol class="small mb-2 ps-3">
              <li>Unduh template resmi agar urutan kolom sesuai.</li>
              <li>Isi data bahan baku pada baris baru (mendukung <code>.xlsx</code>, <code>.xls</code> XML, atau <code>.csv</code>).</li>
              <li>Jika Kode Bahan sudah ada, datanya akan diperbarui otomatis.</li>
            </ol>
            <a href="<?= e(app_url('export.php?type=template_materials&format=xlsx')) ?>" class="btn btn-sm btn-primary">
              <i class="bi bi-download me-1"></i>Unduh Template Excel (.xlsx)
            </a>
          </div>
          <label class="form-label">Pilih File Excel (.xlsx / .xls / .csv)</label>
          <input type="file" name="import_file" class="form-control" accept=".xlsx,.xls,.csv" required>
        </div>
        <div class="modal-footer border-0 bg-light rounded-bottom-4">
          <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary"><i class="bi bi-upload me-1"></i>Proses Import</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php
$extraScripts = '<script>
const defaultNextCode = ' . json_encode($nextCode) . ';
let matModalObj = null;

function getMatModal() {
  if (!matModalObj) {
    matModalObj = new bootstrap.Modal(document.getElementById("materialFormModal"));
  }
  return matModalObj;
}

function selectMatEmoji(emoji) {
  const wrapper = document.querySelector("#materialFormModal .emoji-picker-wrapper");
  if (!wrapper) return;
  wrapper.querySelector("#matEmojiInput").value = emoji;
  wrapper.querySelector("#matEmojiPreview").textContent = emoji;
  wrapper.querySelectorAll(".emoji-choice-btn").forEach(btn => {
    btn.classList.toggle("selected", btn.getAttribute("data-emoji") === emoji);
  });
}

function openAddMaterialModal() {
  document.getElementById("materialModalTitle").textContent = "🥣 Tambah Bahan Baku Baru";
  document.getElementById("matAction").value = "create";
  document.getElementById("matId").value = "";
  document.getElementById("matCode").value = defaultNextCode;
  document.getElementById("matName").value = "";
  document.getElementById("matCategory").value = "Bahan Utama";
  document.getElementById("matUnit").value = "kg";
  document.getElementById("matPrice").value = "";
  document.getElementById("matStock").value = "0";
  document.getElementById("matMinStock").value = "5";
  document.getElementById("matSupplier").value = "";
  document.getElementById("matNotes").value = "";
  selectMatEmoji("🥣");
  getMatModal().show();
}

function openEditMaterialModal(item) {
  document.getElementById("materialModalTitle").textContent = "✏️ Edit Bahan Baku";
  document.getElementById("matAction").value = "update";
  document.getElementById("matId").value = item.id;
  document.getElementById("matCode").value = item.code || "";
  document.getElementById("matName").value = item.name || "";
  document.getElementById("matCategory").value = item.category || "Bahan Utama";
  document.getElementById("matUnit").value = item.unit || "kg";
  document.getElementById("matPrice").value = item.unit_price || 0;
  document.getElementById("matStock").value = item.stock_qty || 0;
  document.getElementById("matMinStock").value = item.min_stock || 0;
  document.getElementById("matSupplier").value = item.supplier || "";
  document.getElementById("matNotes").value = item.notes || "";
  selectMatEmoji(item.icon_emoji || "🥣");
  getMatModal().show();
}
</script>';
?>
<?php endif; ?>

<?php include __DIR__ . '/includes/layout_footer.php'; ?>
