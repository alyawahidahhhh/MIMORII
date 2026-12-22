<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_role(['admin', 'staff']);
$pdo = db();
$settings = get_app_settings();
$pageTitle = 'Bulk Input Bahan Baku';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $names = $_POST['name'] ?? [];
    $codes = $_POST['code'] ?? [];
    $emojis = $_POST['icon_emoji'] ?? [];
    $categories = $_POST['category'] ?? [];
    $units = $_POST['unit'] ?? [];
    $prices = $_POST['unit_price'] ?? [];
    $stocks = $_POST['stock_qty'] ?? [];
    $minStocks = $_POST['min_stock'] ?? [];
    $suppliers = $_POST['supplier'] ?? [];
    $notesList = $_POST['notes'] ?? [];

    $rowsToInsert = [];
    $rowCount = is_array($names) ? count($names) : 0;
    for ($i = 0; $i < $rowCount; $i++) {
        $name = trim((string)($names[$i] ?? ''));
        if ($name === '') {
            continue;
        }
        $rowsToInsert[] = [
            'code' => strtoupper(trim((string)($codes[$i] ?? ''))),
            'icon_emoji' => trim((string)($emojis[$i] ?? '🥣')) ?: '🥣',
            'name' => $name,
            'category' => trim((string)($categories[$i] ?? 'Bahan Utama')) ?: 'Bahan Utama',
            'unit' => trim((string)($units[$i] ?? 'kg')) ?: 'kg',
            'unit_price' => max(0, sanitize_decimal($prices[$i] ?? 0)),
            'stock_qty' => max(0, sanitize_decimal($stocks[$i] ?? 0)),
            'min_stock' => max(0, sanitize_decimal($minStocks[$i] ?? 0)),
            'supplier' => trim((string)($suppliers[$i] ?? '')),
            'notes' => trim((string)($notesList[$i] ?? '')),
        ];
    }

    if (empty($rowsToInsert)) {
        set_flash('warning', 'Isi minimal satu baris nama bahan baku sebelum menyimpan.');
        redirect(app_url('materials_bulk.php'));
    }

    try {
        $pdo->beginTransaction();
        $prefix = $settings['material_prefix'] ?? 'BHN';
        $baseNext = generate_next_code($pdo, 'raw_materials', 'code', $prefix);
        $parts = explode('-', $baseNext);
        $seqNum = (int)end($parts);

        $stmt = $pdo->prepare(
            'INSERT INTO raw_materials (code, name, category, unit, unit_price, stock_qty, min_stock, icon_emoji, supplier, notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $savedNames = [];
        foreach ($rowsToInsert as $item) {
            $code = $item['code'];
            if ($code === '') {
                $code = $prefix . '-' . str_pad((string)$seqNum, 3, '0', STR_PAD_LEFT);
                $seqNum++;
            }
            $stmt->execute([
                $code,
                $item['name'],
                $item['category'],
                $item['unit'],
                $item['unit_price'],
                $item['stock_qty'],
                $item['min_stock'],
                $item['icon_emoji'],
                $item['supplier'],
                $item['notes'],
                current_user()['id'],
            ]);
            $savedNames[] = $code . ' (' . $item['name'] . ')';
        }

        $pdo->commit();
        $totalSaved = count($savedNames);
        log_activity($pdo, 'tambah', 'bahan_baku', null, "Bulk Input menyimpan {$totalSaved} bahan baku sekaligus: " . implode(', ', array_slice($savedNames, 0, 5)) . ($totalSaved > 5 ? ', dll.' : '.'));
        set_flash('success', "Berhasil menyimpan {$totalSaved} bahan baku sekaligus ke database!");
        redirect(app_url('materials.php'));
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ((int)($e->errorInfo[1] ?? 0) === 1062) {
            set_flash('danger', 'Ada Kode Bahan yang duplikat dengan data yang sudah tersimpan. Kosongkan kolom Kode agar terisi otomatis.');
        } else {
            set_flash('danger', 'Gagal menyimpan bulk input: ' . $e->getMessage());
        }
        redirect(app_url('materials_bulk.php'));
    }
}

$nextCode = generate_next_code($pdo, 'raw_materials', 'code', $settings['material_prefix'] ?? 'BHN');
$parts = explode('-', $nextCode);
$startSeq = (int)end($parts);
$prefix = $settings['material_prefix'] ?? 'BHN';

include __DIR__ . '/includes/layout_header.php';
?>

<div class="mmr-card p-4 mb-4 border-0" style="background: linear-gradient(135deg, #ffffff 0%, #eff6ff 100%); border: 1px solid #bfdbfe !important;">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <h4 class="fw-bold text-primary mb-1">📋 Input Banyak Bahan Baku Sekaligus (Bulk Input)</h4>
      <p class="text-secondary mb-0">Masukkan banyak bahan baku dalam satu layar tanpa bolak-balik membuka formulir. Kode otomatis disiapkan atau dapat dikosongkan untuk penomoran berurutan.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <button type="button" class="btn btn-outline-primary bg-white" onclick="addBulkRows(3)">
        <i class="bi bi-plus-lg me-1"></i>Tambah 3 Baris
      </button>
      <button type="button" class="btn btn-outline-primary bg-white" data-bs-toggle="modal" data-bs-target="#quickPasteModal">
        <i class="bi bi-clipboard-plus me-1"></i>Tempel Daftar Cepat
      </button>
      <a href="<?= e(app_url('materials.php')) ?>" class="btn btn-light border">
        <i class="bi bi-arrow-left me-1"></i>Kembali
      </a>
    </div>
  </div>
</div>

<form method="POST" id="bulkMaterialForm">
  <?= csrf_field() ?>
  <div class="mmr-card">
    <div class="mmr-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div class="fw-bold text-primary"><i class="bi bi-grid-3x3-gap me-2"></i>Lembar Kerja Input Massal Bahan Baku</div>
      <div class="small text-secondary">Baris dengan kolom <strong>Nama Bahan</strong> kosong tidak akan disimpan.</div>
    </div>

    <div class="table-responsive">
      <table class="table mmr-table align-middle" id="bulkTable">
        <thead>
          <tr>
            <th style="width:48px;">#</th>
            <th style="min-width:90px;">Ikon</th>
            <th style="min-width:125px;">Kode</th>
            <th style="min-width:220px;">Nama Bahan Baku <span class="text-danger">*</span></th>
            <th style="min-width:165px;">Kategori</th>
            <th style="min-width:110px;">Satuan</th>
            <th style="min-width:140px;">Harga Satuan (Rp)</th>
            <th style="min-width:105px;">Stok Awal</th>
            <th style="min-width:105px;">Min Stok</th>
            <th style="min-width:150px;">Supplier</th>
            <th style="width:90px;" class="text-center">Aksi</th>
          </tr>
        </thead>
        <tbody id="bulkTbody">
          <?php for ($i = 0; $i < 5; $i++): ?>
            <?php $autoCode = $prefix . '-' . str_pad((string)($startSeq + $i), 3, '0', STR_PAD_LEFT); ?>
            <tr class="bulk-row">
              <td class="row-num fw-bold text-secondary"><?= $i + 1 ?></td>
              <td>
                <select name="icon_emoji[]" class="form-select text-center fs-5 px-2">
                  <?php foreach (emoji_presets_materials() as $em => $lbl): ?>
                    <option value="<?= e($em) ?>" <?= $i === 0 && $em === '🥣' ? 'selected' : '' ?>><?= e($em) ?> <?= e($lbl) ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td><input type="text" name="code[]" class="form-control code-input" value="<?= e($autoCode) ?>" placeholder="Otomatis"></td>
              <td><input type="text" name="name[]" class="form-control name-input" placeholder="Contoh: Gula Aren Bubuk"></td>
              <td>
                <select name="category[]" class="form-select">
                  <?php foreach (material_categories() as $cat): ?>
                    <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td>
                <select name="unit[]" class="form-select">
                  <?php foreach (material_units() as $u): ?>
                    <option value="<?= e($u) ?>"><?= e($u) ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td><input type="number" step="0.01" min="0" name="unit_price[]" class="form-control text-end price-input" placeholder="0"></td>
              <td><input type="number" step="0.01" min="0" name="stock_qty[]" class="form-control text-end" value="0"></td>
              <td><input type="number" step="0.01" min="0" name="min_stock[]" class="form-control text-end" value="5"></td>
              <td><input type="text" name="supplier[]" class="form-control" placeholder="Opsional"><input type="hidden" name="notes[]" value=""></td>
              <td class="text-center text-nowrap">
                <button type="button" class="btn btn-sm btn-outline-primary" title="Duplikat Baris" onclick="duplicateBulkRow(this)"><i class="bi bi-copy"></i></button>
                <button type="button" class="btn btn-sm btn-outline-danger" title="Hapus Baris" onclick="removeBulkRow(this)"><i class="bi bi-x-lg"></i></button>
              </td>
            </tr>
          <?php endfor; ?>
        </tbody>
      </table>
    </div>

    <div class="p-4 bg-light border-top d-flex flex-wrap justify-content-between align-items-center gap-3 rounded-bottom-4">
      <div class="d-flex align-items-center gap-3">
        <button type="button" class="btn btn-outline-primary bg-white" onclick="addBulkRows(1)">
          <i class="bi bi-plus-circle me-1"></i>Tambah 1 Baris
        </button>
        <div class="small text-secondary">
          Baris siap simpan: <strong id="filledCountBadge" class="text-primary fs-6">0</strong> bahan
        </div>
      </div>
      <button type="submit" class="btn btn-primary btn-lg px-4 shadow-sm">
        <i class="bi bi-cloud-check me-2"></i>Simpan Semua Bahan Baku
      </button>
    </div>
  </div>
</form>

<!-- Modal Tempel Daftar Cepat -->
<div class="modal fade" id="quickPasteModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content border-0 shadow rounded-4">
      <div class="modal-header bg-primary text-white rounded-top-4">
        <h5 class="modal-title fw-bold"><i class="bi bi-clipboard-plus me-2"></i>Tempel Daftar Bahan Cepat</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-4">
        <p class="text-secondary mb-2">Masukkan satu bahan per baris dengan format: <code>Nama Bahan; Satuan; Harga; Stok; Supplier</code> (bisa juga copy-paste langsung dari Excel/Tab).</p>
        <textarea id="quickPasteTextarea" class="form-control font-monospace" rows="7" placeholder="Wijen Putih Sangrai; kg; 45000; 8; Toko Bahan Kue Jaya
Kacang Tanah Kupas; kg; 32000; 15; Agen Sembako Makmur
Plastik Seal 10x15; pcs; 450; 500; Packindo"></textarea>
      </div>
      <div class="modal-footer border-0 bg-light rounded-bottom-4">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Tutup</button>
        <button type="button" class="btn btn-primary" onclick="applyQuickPaste()"><i class="bi bi-magic me-1"></i>Masukkan ke Tabel</button>
      </div>
    </div>
  </div>
</div>

<?php
$extraScripts = '<script>
const bulkPrefix = ' . json_encode($prefix) . ';
let nextSeqCounter = ' . ($startSeq + 5) . ';

function reindexBulkRows() {
  const rows = document.querySelectorAll("#bulkTbody .bulk-row");
  let filled = 0;
  rows.forEach((tr, idx) => {
    tr.querySelector(".row-num").textContent = idx + 1;
    const nameVal = (tr.querySelector(".name-input").value || "").trim();
    if (nameVal !== "") filled++;
  });
  document.getElementById("filledCountBadge").textContent = filled;
}

document.getElementById("bulkTbody").addEventListener("input", function(e) {
  if (e.target.classList.contains("name-input")) {
    reindexBulkRows();
  }
});

function createRowElement() {
  const template = document.querySelector("#bulkTbody .bulk-row");
  const clone = template.cloneNode(true);
  const seqStr = String(nextSeqCounter++).padStart(3, "0");
  clone.querySelector(".code-input").value = bulkPrefix + "-" + seqStr;
  clone.querySelector(".name-input").value = "";
  clone.querySelector(".price-input").value = "";
  clone.querySelector("input[name=\'stock_qty[]\']").value = "0";
  clone.querySelector("input[name=\'min_stock[]\']").value = "5";
  clone.querySelector("input[name=\'supplier[]\']").value = "";
  return clone;
}

function addBulkRows(count) {
  const tbody = document.getElementById("bulkTbody");
  for (let i = 0; i < count; i++) {
    tbody.appendChild(createRowElement());
  }
  reindexBulkRows();
}

function duplicateBulkRow(btn) {
  const tr = btn.closest(".bulk-row");
  const clone = tr.cloneNode(true);
  const seqStr = String(nextSeqCounter++).padStart(3, "0");
  clone.querySelector(".code-input").value = bulkPrefix + "-" + seqStr;
  tr.parentNode.insertBefore(clone, tr.nextSibling);
  reindexBulkRows();
}

function removeBulkRow(btn) {
  const tbody = document.getElementById("bulkTbody");
  if (tbody.querySelectorAll(".bulk-row").length <= 1) {
    const tr = btn.closest(".bulk-row");
    tr.querySelector(".name-input").value = "";
    tr.querySelector(".price-input").value = "";
  } else {
    btn.closest(".bulk-row").remove();
  }
  reindexBulkRows();
}

function applyQuickPaste() {
  const raw = document.getElementById("quickPasteTextarea").value.trim();
  if (!raw) return;
  const lines = raw.split(/\\r?\\n/).map(l => l.trim()).filter(Boolean);
  const tbody = document.getElementById("bulkTbody");

  lines.forEach(line => {
    const cols = line.includes("\\t") ? line.split("\\t") : (line.includes(";") ? line.split(";") : line.split(","));
    // Cari baris kosong pertama atau buat baru
    let targetRow = Array.from(tbody.querySelectorAll(".bulk-row")).find(r => r.querySelector(".name-input").value.trim() === "");
    if (!targetRow) {
      targetRow = createRowElement();
      tbody.appendChild(targetRow);
    }
    targetRow.querySelector(".name-input").value = (cols[0] || "").trim();
    if (cols[1]) {
      const unitSel = targetRow.querySelector("select[name=\'unit[]\']");
      const u = cols[1].trim().toLowerCase();
      Array.from(unitSel.options).forEach(opt => {
        if (opt.value.toLowerCase() === u) unitSel.value = opt.value;
      });
    }
    if (cols[2]) targetRow.querySelector(".price-input").value = cols[2].replace(/[^0-9.]/g, "");
    if (cols[3]) targetRow.querySelector("input[name=\'stock_qty[]\']").value = cols[3].replace(/[^0-9.]/g, "");
    if (cols[4]) targetRow.querySelector("input[name=\'supplier[]\']").value = cols[4].trim();
  });

  reindexBulkRows();
  bootstrap.Modal.getInstance(document.getElementById("quickPasteModal")).hide();
}
</script>';
include __DIR__ . '/includes/layout_footer.php';
?>
