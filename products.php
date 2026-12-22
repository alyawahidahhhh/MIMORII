<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/lib/SimpleXlsxReader.php';

require_login();
$pdo = db();
$settings = get_app_settings();
$pageTitle = 'Produk Cemilan MIMORII';
$canEdit = has_role(['admin', 'staff']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!$canEdit) {
        set_flash('danger', 'Anda tidak memiliki izin untuk mengubah data produk.');
        redirect(app_url('products.php'));
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $name = trim($_POST['name'] ?? '');
        $category = trim($_POST['category'] ?? 'Cemilan Gurih & Pedas');
        $unit = trim($_POST['unit'] ?? 'Pouch 150g');
        $sellingPrice = max(0, sanitize_decimal($_POST['selling_price'] ?? 0));
        $iconEmoji = trim($_POST['icon_emoji'] ?? '🍪') ?: '🍪';
        $description = trim($_POST['description'] ?? '');

        if ($name === '') {
            set_flash('danger', 'Nama produk cemilan wajib diisi.');
            redirect(app_url('products.php'));
        }
        if ($code === '') {
            $code = generate_next_code($pdo, 'products', 'code', $settings['product_prefix'] ?? 'SNK');
        }

        try {
            if ($action === 'create') {
                $stmt = $pdo->prepare(
                    'INSERT INTO products (code, name, category, unit, selling_price, icon_emoji, description, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$code, $name, $category, $unit, $sellingPrice, $iconEmoji, $description, current_user()['id']]);
                $newId = (int)$pdo->lastInsertId();
                log_activity($pdo, 'tambah', 'produk', $newId, "Menambahkan produk cemilan {$code} - {$name} (Harga jual " . rupiah($sellingPrice) . ").");
                set_flash('success', "Produk {$name} berhasil ditambahkan.");
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE products
                     SET code = ?, name = ?, category = ?, unit = ?, selling_price = ?, icon_emoji = ?, description = ?
                     WHERE id = ? AND deleted_at IS NULL'
                );
                $stmt->execute([$code, $name, $category, $unit, $sellingPrice, $iconEmoji, $description, $id]);
                log_activity($pdo, 'edit', 'produk', $id, "Memperbarui produk cemilan {$code} - {$name}.");
                set_flash('success', "Data produk {$name} berhasil diperbarui.");
            }
        } catch (PDOException $e) {
            if ((int)$e->errorInfo[1] === 1062) {
                set_flash('danger', "Kode produk {$code} sudah dipakai.");
            } else {
                set_flash('danger', 'Gagal menyimpan produk: ' . $e->getMessage());
            }
        }
        redirect(app_url('products.php'));
    }

    if ($action === 'soft_delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT code, name FROM products WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if ($row && soft_delete_record($pdo, 'products', $id, 'produk', "produk {$row['code']} - {$row['name']}")) {
            set_flash('success', "Produk {$row['name']} dipindahkan ke Riwayat Penghapusan.");
        } else {
            set_flash('warning', 'Produk tidak ditemukan atau sudah dihapus.');
        }
        redirect(app_url('products.php'));
    }

    if ($action === 'import_excel') {
        if (empty($_FILES['import_file']['tmp_name']) || (int)$_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
            set_flash('danger', 'Pilih file Excel (.xlsx / .xls / .csv) yang valid.');
            redirect(app_url('products.php'));
        }
        try {
            $rows = SimpleXlsxReader::parseFile($_FILES['import_file']['tmp_name'], $_FILES['import_file']['name'] ?? '');
            if (count($rows) < 2) {
                throw new RuntimeException('File import kosong atau hanya berisi header.');
            }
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

            $findCol = function ($kws) use ($headers) {
                foreach ($headers as $ci => $h) {
                    foreach ($kws as $kw) {
                        if (strpos($h, $kw) !== false) return $ci;
                    }
                }
                return -1;
            };

            $cCode = $findCol(['kode', 'code']);
            $cName = $findCol(['nama', 'name']);
            $cCat = $findCol(['kategori', 'category']);
            $cUnit = $findCol(['satuan', 'kemasan', 'unit']);
            $cSell = $findCol(['harga', 'jual', 'price']);
            $cEmoji = $findCol(['ikon', 'emoji']);
            $cDesc = $findCol(['deskripsi', 'keterangan', 'desc']);

            if ($cName === -1) {
                throw new RuntimeException('Kolom "Nama Produk" tidak ditemukan.');
            }

            $inserted = 0;
            $updated = 0;
            $pdo->beginTransaction();
            for ($i = $headerIdx + 1; $i < count($rows); $i++) {
                $r = $rows[$i];
                $name = trim((string)($r[$cName] ?? ''));
                if ($name === '') continue;
                $code = $cCode >= 0 ? strtoupper(trim((string)($r[$cCode] ?? ''))) : '';
                if ($code === '') {
                    $code = generate_next_code($pdo, 'products', 'code', $settings['product_prefix'] ?? 'SNK');
                }
                $cat = $cCat >= 0 ? (trim((string)($r[$cCat] ?? '')) ?: 'Cemilan Gurih & Pedas') : 'Cemilan Gurih & Pedas';
                $unit = $cUnit >= 0 ? (trim((string)($r[$cUnit] ?? '')) ?: 'Pouch 150g') : 'Pouch 150g';
                $sell = $cSell >= 0 ? max(0, sanitize_decimal($r[$cSell] ?? 0)) : 0;
                $emoji = $cEmoji >= 0 ? (trim((string)($r[$cEmoji] ?? '')) ?: '🍪') : '🍪';
                $desc = $cDesc >= 0 ? trim((string)($r[$cDesc] ?? '')) : '';

                $chk = $pdo->prepare('SELECT id FROM products WHERE code = ? LIMIT 1');
                $chk->execute([$code]);
                $existId = $chk->fetchColumn();
                if ($existId) {
                    $upd = $pdo->prepare('UPDATE products SET name=?, category=?, unit=?, selling_price=?, icon_emoji=?, description=?, deleted_at=NULL, deleted_by=NULL, deleted_by_name=NULL WHERE id=?');
                    $upd->execute([$name, $cat, $unit, $sell, $emoji, $desc, $existId]);
                    $updated++;
                } else {
                    $ins = $pdo->prepare('INSERT INTO products (code, name, category, unit, selling_price, icon_emoji, description, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                    $ins->execute([$code, $name, $cat, $unit, $sell, $emoji, $desc, current_user()['id']]);
                    $inserted++;
                }
            }
            $pdo->commit();
            log_activity($pdo, 'tambah', 'produk', null, "Import Excel produk: {$inserted} baru, {$updated} diperbarui.");
            set_flash('success', "Import produk berhasil: {$inserted} ditambahkan, {$updated} diperbarui.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('danger', 'Gagal import produk: ' . $e->getMessage());
        }
        redirect(app_url('products.php'));
    }
}

$search = trim($_GET['q'] ?? '');
$catFilter = trim($_GET['category'] ?? '');
$sql = "
    SELECT p.*,
           COUNT(pb.id) AS total_batches,
           COALESCE(AVG(pb.hpp_per_unit), 0) AS avg_hpp,
           COALESCE(SUM(pb.quantity_produced), 0) AS total_produced
    FROM products p
    LEFT JOIN production_batches pb ON pb.product_id = p.id AND pb.deleted_at IS NULL
    WHERE p.deleted_at IS NULL
";
$params = [];
if ($search !== '') {
    $sql .= ' AND (p.name LIKE ? OR p.code LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
}
if ($catFilter !== '') {
    $sql .= ' AND p.category = ?';
    $params[] = $catFilter;
}
$sql .= ' GROUP BY p.id ORDER BY p.code ASC, p.id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

$nextCode = generate_next_code($pdo, 'products', 'code', $settings['product_prefix'] ?? 'SNK');

include __DIR__ . '/includes/layout_header.php';
?>

<!-- Toolbar -->
<div class="mmr-card p-3 p-md-4 mb-4">
  <div class="row g-3 align-items-center">
    <div class="col-lg-6">
      <form method="GET" class="row g-2">
        <div class="col-sm-6">
          <div class="input-group">
            <span class="input-group-text bg-white text-primary"><i class="bi bi-search"></i></span>
            <input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Cari kode atau nama produk...">
          </div>
        </div>
        <div class="col-sm-4">
          <select name="category" class="form-select" onchange="this.form.submit()">
            <option value="">Semua Kategori</option>
            <?php foreach (product_categories() as $cat): ?>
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
          <li><a class="dropdown-item py-2" href="<?= e(app_url('export.php?type=products&format=xlsx')) ?>"><i class="bi bi-file-earmark-excel text-success me-2"></i>Export Excel (.xlsx)</a></li>
          <li><a class="dropdown-item py-2" href="<?= e(app_url('export.php?type=products&format=xls')) ?>"><i class="bi bi-file-earmark-spreadsheet text-success me-2"></i>Export Excel (.xls)</a></li>
          <li><a class="dropdown-item py-2" href="<?= e(app_url('export.php?type=products&format=pdf')) ?>"><i class="bi bi-file-earmark-pdf text-danger me-2"></i>Export PDF (.pdf)</a></li>
        </ul>
      </div>

      <?php if ($canEdit): ?>
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#importProductModal">
          <i class="bi bi-upload me-1"></i>Import Excel
        </button>
        <button type="button" class="btn btn-primary" onclick="openAddProductModal()">
          <i class="bi bi-plus-circle me-1"></i>Tambah Produk
        </button>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Kartu Grid Produk Cemilan MIMORII -->
<?php if (empty($products)): ?>
  <div class="mmr-card p-5 text-center text-secondary">
    <div style="font-size:3rem;">🍪</div>
    <h5 class="fw-bold text-dark mt-2">Belum Ada Produk Ditemukan</h5>
    <p class="mb-0">Tambahkan varian produk cemilan MIMORII terlebih dahulu.</p>
  </div>
<?php else: ?>
  <div class="row g-4 mb-4">
    <?php foreach ($products as $p): ?>
      <?php
        $avgHpp = (float)$p['avg_hpp'];
        $sell = (float)$p['selling_price'];
        $margin = $sell > 0 && $avgHpp > 0 ? (($sell - $avgHpp) / $sell) * 100 : 0;
      ?>
      <div class="col-md-6 col-xl-4">
        <div class="mmr-card h-100 d-flex flex-column">
          <div class="p-4 flex-grow-1">
            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
              <div class="d-flex align-items-center gap-3 min-w-0">
                <div class="mmr-emoji-avatar lg"><?= e($p['icon_emoji']) ?></div>
                <div class="min-w-0">
                  <span class="badge bg-primary-subtle text-primary mb-1"><?= e($p['code']) ?></span>
                  <h5 class="fw-bold text-dark mb-0 text-truncate" title="<?= e($p['name']) ?>"><?= e($p['name']) ?></h5>
                  <div class="small text-secondary"><?= e($p['category']) ?> &bull; <?= e($p['unit']) ?></div>
                </div>
              </div>
            </div>

            <p class="small text-secondary mb-3" style="min-height: 40px;">
              <?= e($p['description'] ?: 'Produk cemilan unggulan MIMORII.') ?>
            </p>

            <div class="bg-light rounded-3 p-3 border d-grid gap-2">
              <div class="d-flex justify-content-between align-items-center">
                <span class="small text-secondary">Harga Jual</span>
                <span class="fw-bold text-dark tabular-nums"><?= e(rupiah($sell)) ?></span>
              </div>
              <div class="d-flex justify-content-between align-items-center">
                <span class="small text-secondary">Rata-rata HPP / Unit</span>
                <span class="fw-bold text-primary tabular-nums"><?= $avgHpp > 0 ? e(rupiah($avgHpp)) : '<span class="text-muted">Belum dihitung</span>' ?></span>
              </div>
              <div class="d-flex justify-content-between align-items-center">
                <span class="small text-secondary">Estimasi Margin</span>
                <?php if ($avgHpp > 0 && $sell > 0): ?>
                  <span class="badge <?= $margin >= 25 ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' ?> px-2 py-1">
                    <?= number_format($margin, 1, ',', '.') ?>% (<?= e(rupiah($sell - $avgHpp)) ?>)
                  </span>
                <?php else: ?>
                  <span class="small text-muted">-</span>
                <?php endif; ?>
              </div>
              <div class="d-flex justify-content-between align-items-center border-top pt-2 mt-1 small text-secondary">
                <span>Total Produksi</span>
                <strong><?= (int)$p['total_batches'] ?> batch (<?= format_number($p['total_produced'], 0) ?> <?= e($p['unit']) ?>)</strong>
              </div>
            </div>
          </div>

          <div class="px-4 py-3 bg-light border-top rounded-bottom-4 d-flex justify-content-between align-items-center gap-2">
            <?php if ($canEdit): ?>
              <a href="<?= e(app_url('production_form.php?product_id=' . (int)$p['id'])) ?>" class="btn btn-sm btn-primary">
                <i class="bi bi-calculator me-1"></i>Hitung Produksi
              </a>
              <div class="d-flex gap-1">
                <button type="button" class="btn btn-sm btn-outline-primary bg-white"
                  onclick='openEditProductModal(<?= json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                  <i class="bi bi-pencil-square"></i> Edit
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger bg-white"
                  data-bs-toggle="modal" data-bs-target="#confirmSoftDeleteModal"
                  data-id="<?= (int)$p['id'] ?>"
                  data-name="<?= e($p['icon_emoji'] . ' ' . $p['name'] . ' (' . $p['code'] . ')') ?>">
                  <i class="bi bi-trash3"></i>
                </button>
              </div>
            <?php else: ?>
              <a href="<?= e(app_url('productions.php?product_id=' . (int)$p['id'])) ?>" class="btn btn-sm btn-outline-primary w-100">
                <i class="bi bi-file-earmark-text me-1"></i>Lihat Laporan Produksi
              </a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($canEdit): ?>
<!-- Modal Tambah / Edit Produk -->
<div class="modal fade" id="productFormModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content border-0 shadow rounded-4">
      <div class="modal-header bg-primary text-white rounded-top-4">
        <h5 class="modal-title fw-bold" id="productModalTitle">🍪 Tambah Produk Cemilan</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" id="prodAction" value="create">
        <input type="hidden" name="id" id="prodId" value="">
        <div class="modal-body p-4">
          <div class="row g-3">
            <div class="col-12 emoji-picker-wrapper">
              <label class="form-label">Pilih Ikon / Ilustrasi Produk</label>
              <div class="d-flex align-items-center gap-3 mb-2">
                <div class="mmr-emoji-avatar lg emoji-preview-box" id="prodEmojiPreview">🍪</div>
                <input type="hidden" name="icon_emoji" id="prodEmojiInput" class="emoji-target-input" value="🍪">
                <div class="small text-secondary">Ikon muncul di kartu produk, grafik dashboard, dan laporan produksi.</div>
              </div>
              <div class="emoji-picker-grid">
                <?php foreach (emoji_presets_products() as $em => $label): ?>
                  <button type="button" class="emoji-choice-btn <?= $em === '🍪' ? 'selected' : '' ?>" data-emoji="<?= e($em) ?>" title="<?= e($label) ?>"><?= e($em) ?></button>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="col-md-4">
              <label class="form-label">Kode Produk</label>
              <input type="text" name="code" id="prodCode" class="form-control" value="<?= e($nextCode) ?>" required>
            </div>
            <div class="col-md-8">
              <label class="form-label">Nama Produk Cemilan <span class="text-danger">*</span></label>
              <input type="text" name="name" id="prodName" class="form-control" placeholder="Contoh: Keripik Pisang Cokelat Lumer" required>
            </div>

            <div class="col-md-4">
              <label class="form-label">Kategori</label>
              <select name="category" id="prodCategory" class="form-select">
                <?php foreach (product_categories() as $cat): ?>
                  <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Satuan / Kemasan</label>
              <select name="unit" id="prodUnit" class="form-select">
                <?php foreach (product_units() as $u): ?>
                  <option value="<?= e($u) ?>"><?= e($u) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Harga Jual per Unit (Rp)</label>
              <input type="number" step="0.01" min="0" name="selling_price" id="prodPrice" class="form-control" placeholder="18000" required>
            </div>

            <div class="col-12">
              <label class="form-label">Deskripsi Produk</label>
              <textarea name="description" id="prodDesc" class="form-control" rows="2" placeholder="Varian rasa, ukuran kemasan, atau keunggulan produk..."></textarea>
            </div>
          </div>
        </div>
        <div class="modal-footer border-0 bg-light rounded-bottom-4">
          <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i>Simpan Produk</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Import Excel Produk -->
<div class="modal fade" id="importProductModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow rounded-4">
      <div class="modal-header bg-primary text-white rounded-top-4">
        <h5 class="modal-title fw-bold"><i class="bi bi-file-earmark-arrow-up me-2"></i>Import Produk Cemilan</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="import_excel">
        <div class="modal-body p-4">
          <div class="alert alert-primary bg-primary-subtle border-0 rounded-3 mb-3">
            <div class="small mb-2">Unduh template Excel resmi produk untuk memudahkan pengisian data massal.</div>
            <a href="<?= e(app_url('export.php?type=template_products&format=xlsx')) ?>" class="btn btn-sm btn-primary">
              <i class="bi bi-download me-1"></i>Unduh Template Produk (.xlsx)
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
const defaultNextProdCode = ' . json_encode($nextCode) . ';
let prodModalObj = null;

function getProdModal() {
  if (!prodModalObj) {
    prodModalObj = new bootstrap.Modal(document.getElementById("productFormModal"));
  }
  return prodModalObj;
}

function selectProdEmoji(emoji) {
  const wrapper = document.querySelector("#productFormModal .emoji-picker-wrapper");
  if (!wrapper) return;
  wrapper.querySelector("#prodEmojiInput").value = emoji;
  wrapper.querySelector("#prodEmojiPreview").textContent = emoji;
  wrapper.querySelectorAll(".emoji-choice-btn").forEach(btn => {
    btn.classList.toggle("selected", btn.getAttribute("data-emoji") === emoji);
  });
}

function openAddProductModal() {
  document.getElementById("productModalTitle").textContent = "🍪 Tambah Produk Cemilan";
  document.getElementById("prodAction").value = "create";
  document.getElementById("prodId").value = "";
  document.getElementById("prodCode").value = defaultNextProdCode;
  document.getElementById("prodName").value = "";
  document.getElementById("prodCategory").value = "Cemilan Gurih & Pedas";
  document.getElementById("prodUnit").value = "Pouch 150g";
  document.getElementById("prodPrice").value = "";
  document.getElementById("prodDesc").value = "";
  selectProdEmoji("🍪");
  getProdModal().show();
}

function openEditProductModal(item) {
  document.getElementById("productModalTitle").textContent = "✏️ Edit Produk Cemilan";
  document.getElementById("prodAction").value = "update";
  document.getElementById("prodId").value = item.id;
  document.getElementById("prodCode").value = item.code || "";
  document.getElementById("prodName").value = item.name || "";
  document.getElementById("prodCategory").value = item.category || "Cemilan Gurih & Pedas";
  document.getElementById("prodUnit").value = item.unit || "Pouch 150g";
  document.getElementById("prodPrice").value = item.selling_price || 0;
  document.getElementById("prodDesc").value = item.description || "";
  selectProdEmoji(item.icon_emoji || "🍪");
  getProdModal().show();
}
</script>';
?>
<?php endif; ?>

<?php include __DIR__ . '/includes/layout_footer.php'; ?>
