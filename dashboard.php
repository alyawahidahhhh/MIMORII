<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();
$pdo = db();
$pageTitle = 'Dashboard Biaya Produksi';

// Filter periode opsional
$selectedYear = $_GET['year'] ?? '';
$whereFilter = 'pb.deleted_at IS NULL';
$params = [];
if ($selectedYear !== '' && ctype_digit($selectedYear)) {
    $whereFilter .= ' AND YEAR(pb.production_date) = ?';
    $params[] = (int)$selectedYear;
}

// 1. KPI Summary
$kpiStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_batches,
        COALESCE(SUM(pb.total_production_cost), 0) AS sum_total_cost,
        COALESCE(SUM(pb.total_material_cost), 0) AS sum_material_cost,
        COALESCE(SUM(pb.total_labor_cost), 0) AS sum_labor_cost,
        COALESCE(SUM(pb.total_overhead_cost), 0) AS sum_overhead_cost,
        COALESCE(AVG(pb.hpp_per_unit), 0) AS avg_hpp,
        COALESCE(SUM(pb.quantity_produced), 0) AS sum_units,
        SUM(CASE WHEN pb.approval_status = 'Disetujui' THEN 1 ELSE 0 END) AS approved_count,
        SUM(CASE WHEN pb.approval_status = 'Menunggu Persetujuan' THEN 1 ELSE 0 END) AS pending_count,
        SUM(CASE WHEN pb.approval_status = 'Ditolak' THEN 1 ELSE 0 END) AS rejected_count
    FROM production_batches pb
    WHERE $whereFilter
");
$kpiStmt->execute($params);
$kpi = $kpiStmt->fetch();

$totalMaterialsCount = (int)$pdo->query('SELECT COUNT(*) FROM raw_materials WHERE deleted_at IS NULL')->fetchColumn();
$totalProductsCount = (int)$pdo->query('SELECT COUNT(*) FROM products WHERE deleted_at IS NULL')->fetchColumn();

// 2. Data Grafik Tren Batch Terbaru (maks 8 batch terurut kronologis)
$trendStmt = $pdo->prepare("
    SELECT pb.batch_code, pb.production_date, pb.total_material_cost, pb.total_labor_cost, pb.total_overhead_cost,
           pb.total_production_cost, pb.hpp_per_unit, p.name AS product_name, p.icon_emoji
    FROM production_batches pb
    JOIN products p ON p.id = pb.product_id
    WHERE $whereFilter
    ORDER BY pb.production_date DESC, pb.id DESC
    LIMIT 8
");
$trendStmt->execute($params);
$trendRows = array_reverse($trendStmt->fetchAll());

// 3. Perbandingan HPP Rata-rata vs Harga Jual per Produk
$prodCompStmt = $pdo->query("
    SELECT p.id, p.name, p.icon_emoji, p.selling_price,
           COALESCE(AVG(pb.hpp_per_unit), 0) AS avg_hpp,
           COUNT(pb.id) AS batch_count
    FROM products p
    LEFT JOIN production_batches pb ON pb.product_id = p.id AND pb.deleted_at IS NULL
    WHERE p.deleted_at IS NULL
    GROUP BY p.id, p.name, p.icon_emoji, p.selling_price
    ORDER BY avg_hpp DESC, p.name ASC
");
$productComparisons = $prodCompStmt->fetchAll();

// 4. Batch Terbaru untuk Tabel
$recentStmt = $pdo->prepare("
    SELECT pb.*, p.name AS product_name, p.code AS product_code, p.icon_emoji, p.unit AS product_unit
    FROM production_batches pb
    JOIN products p ON p.id = pb.product_id
    WHERE $whereFilter
    ORDER BY pb.production_date DESC, pb.id DESC
    LIMIT 6
");
$recentStmt->execute($params);
$recentBatches = $recentStmt->fetchAll();

// 5. Bahan Baku Stok Menipis
$lowStockMaterials = $pdo->query("
    SELECT * FROM raw_materials
    WHERE deleted_at IS NULL AND stock_qty <= min_stock
    ORDER BY (stock_qty - min_stock) ASC
    LIMIT 6
")->fetchAll();

// Daftar tahun tersedia
$years = $pdo->query('SELECT DISTINCT YEAR(production_date) AS yr FROM production_batches WHERE deleted_at IS NULL ORDER BY yr DESC')->fetchAll(PDO::FETCH_COLUMN);

include __DIR__ . '/includes/layout_header.php';
?>

<!-- Banner Selamat Datang & Aksi Cepat -->
<div class="mmr-card p-4 mb-4 border-0" style="background: linear-gradient(135deg, #ffffff 0%, #eff6ff 100%); border: 1px solid #bfdbfe !important;">
  <div class="row align-items-center g-3">
    <div class="col-lg-7">
      <div class="d-flex align-items-center gap-3">
        <div class="mmr-emoji-avatar lg">🍪</div>
        <div>
          <h2 class="h4 fw-bold text-primary mb-1">Halo, <?= e(current_user()['full_name']) ?>!</h2>
          <p class="text-secondary mb-0">Pantau ringkasan biaya produksi, HPP per produk cemilan, dan status persetujuan Owner MIMORII secara real-time.</p>
        </div>
      </div>
    </div>
    <div class="col-lg-5 d-flex flex-wrap justify-content-lg-end gap-2">
      <?php if (has_role(['admin', 'staff'])): ?>
        <a href="<?= e(app_url('production_form.php')) ?>" class="btn btn-primary px-3 py-2">
          <i class="bi bi-plus-circle me-1"></i>Hitung Produksi Baru
        </a>
        <a href="<?= e(app_url('materials_bulk.php')) ?>" class="btn btn-outline-primary bg-white px-3 py-2">
          <i class="bi bi-table me-1"></i>Bulk Input Bahan
        </a>
      <?php endif; ?>
      <?php if (has_role(['owner', 'admin'])): ?>
        <a href="<?= e(app_url('approvals.php')) ?>" class="btn btn-outline-primary bg-white px-3 py-2">
          <i class="bi bi-patch-check me-1"></i>Persetujuan (<?= (int)$kpi['pending_count'] ?>)
        </a>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Filter Tahun -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="fw-bold text-dark fs-5">Ringkasan Kinerja Produksi</div>
  <form method="GET" class="d-flex align-items-center gap-2">
    <label for="yearFilter" class="small fw-semibold text-secondary mb-0">Filter Tahun:</label>
    <select name="year" id="yearFilter" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
      <option value="">Semua Periode</option>
      <?php foreach ($years as $yr): ?>
        <option value="<?= (int)$yr ?>" <?= (string)$selectedYear === (string)$yr ? 'selected' : '' ?>>Tahun <?= (int)$yr ?></option>
      <?php endforeach; ?>
    </select>
  </form>
</div>

<!-- 4 Kartu KPI Utama -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3">
    <div class="mmr-kpi-card kpi-blue">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
          <div class="mmr-kpi-label mb-1">Total Biaya Produksi</div>
          <div class="mmr-kpi-value"><?= e(rupiah($kpi['sum_total_cost'])) ?></div>
          <div class="small mt-2 text-white-50">Dari <?= (int)$kpi['total_batches'] ?> batch &bull; <?= format_number($kpi['sum_units'], 0) ?> unit</div>
        </div>
        <div class="mmr-kpi-icon"><i class="bi bi-cash-stack"></i></div>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-3">
    <div class="mmr-kpi-card">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
          <div class="mmr-kpi-label mb-1">Rata-rata HPP / Unit</div>
          <div class="mmr-kpi-value text-primary"><?= e(rupiah($kpi['avg_hpp'])) ?></div>
          <div class="small mt-2 text-secondary">Mencakup <?= $totalProductsCount ?> varian cemilan</div>
        </div>
        <div class="mmr-kpi-icon"><i class="bi bi-calculator"></i></div>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-3">
    <div class="mmr-kpi-card">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
          <div class="mmr-kpi-label mb-1">Status Persetujuan</div>
          <div class="mmr-kpi-value text-success"><?= (int)$kpi['approved_count'] ?> <span class="fs-6 fw-semibold text-secondary">Disetujui</span></div>
          <div class="small mt-2 text-secondary">
            <span class="text-warning-emphasis fw-semibold"><?= (int)$kpi['pending_count'] ?> Menunggu</span> &bull;
            <span class="text-danger fw-semibold"><?= (int)$kpi['rejected_count'] ?> Ditolak</span>
          </div>
        </div>
        <div class="mmr-kpi-icon"><i class="bi bi-patch-check"></i></div>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-xl-3">
    <div class="mmr-kpi-card">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
          <div class="mmr-kpi-label mb-1">Master Bahan Baku</div>
          <div class="mmr-kpi-value text-dark"><?= $totalMaterialsCount ?> <span class="fs-6 fw-semibold text-secondary">Item</span></div>
          <div class="small mt-2 <?= count($lowStockMaterials) > 0 ? 'text-danger fw-semibold' : 'text-success' ?>">
            <?= count($lowStockMaterials) > 0 ? '⚠️ ' . count($lowStockMaterials) . ' bahan stok menipis' : '✅ Semua stok bahan aman' ?>
          </div>
        </div>
        <div class="mmr-kpi-icon"><i class="bi bi-box-seam"></i></div>
      </div>
    </div>
  </div>
</div>

<!-- Grafik Biaya Produksi Modern -->
<div class="row g-4 mb-4">
  <div class="col-lg-8">
    <div class="mmr-card h-100">
      <div class="mmr-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
          <h5 class="fw-bold text-primary mb-0"><i class="bi bi-bar-chart-line me-2"></i>Rincian Biaya Produksi per Batch</h5>
          <div class="small text-secondary">Perbandingan Bahan Baku, Tenaga Kerja Langsung, dan Overhead Pabrik</div>
        </div>
        <span class="badge bg-primary-subtle text-primary px-3 py-2 rounded-pill">8 Batch Terbaru</span>
      </div>
      <div class="p-4">
        <div style="height: 320px;">
          <canvas id="batchCostChart"></canvas>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="mmr-card h-100">
      <div class="mmr-card-header">
        <h5 class="fw-bold text-primary mb-0"><i class="bi bi-pie-chart me-2"></i>Komposisi Biaya</h5>
        <div class="small text-secondary">Proporsi komponen HPP keseluruhan</div>
      </div>
      <div class="p-4 d-flex flex-column justify-content-between">
        <div style="height: 230px;">
          <canvas id="compositionChart"></canvas>
        </div>
        <div class="mt-3 pt-3 border-top small d-grid gap-2">
          <div class="d-flex justify-content-between">
            <span class="text-secondary"><span class="badge me-1" style="background:#1d4ed8;">&nbsp;</span> Bahan Baku Langsung</span>
            <strong class="tabular-nums"><?= e(rupiah($kpi['sum_material_cost'])) ?></strong>
          </div>
          <div class="d-flex justify-content-between">
            <span class="text-secondary"><span class="badge me-1" style="background:#3b82f6;">&nbsp;</span> Tenaga Kerja Langsung</span>
            <strong class="tabular-nums"><?= e(rupiah($kpi['sum_labor_cost'])) ?></strong>
          </div>
          <div class="d-flex justify-content-between">
            <span class="text-secondary"><span class="badge me-1" style="background:#93c5fd;">&nbsp;</span> Overhead Pabrik</span>
            <strong class="tabular-nums"><?= e(rupiah($kpi['sum_overhead_cost'])) ?></strong>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Grafik HPP per Produk & Peringatan Stok -->
<div class="row g-4 mb-4">
  <div class="col-lg-7">
    <div class="mmr-card h-100">
      <div class="mmr-card-header d-flex justify-content-between align-items-center">
        <div>
          <h5 class="fw-bold text-primary mb-0"><i class="bi bi-graph-up-arrow me-2"></i>HPP Rata-rata vs Harga Jual Produk</h5>
          <div class="small text-secondary">Evaluasi margin setiap produk cemilan MIMORII</div>
        </div>
      </div>
      <div class="p-4">
        <div style="height: 290px;">
          <canvas id="productHppChart"></canvas>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="mmr-card h-100">
      <div class="mmr-card-header d-flex justify-content-between align-items-center">
        <div>
          <h5 class="fw-bold text-primary mb-0"><i class="bi bi-exclamation-diamond me-2"></i>Pemantauan Stok Bahan Baku</h5>
          <div class="small text-secondary">Bahan baku yang mendekati atau di bawah batas minimum</div>
        </div>
        <a href="<?= e(app_url('materials.php')) ?>" class="btn btn-sm btn-outline-primary">Lihat Semua</a>
      </div>
      <div class="p-3">
        <?php if (empty($lowStockMaterials)): ?>
          <div class="text-center py-5 text-secondary">
            <div style="font-size:2.5rem;">✅</div>
            <div class="fw-bold mt-2 text-dark">Semua Stok Bahan Baku Aman</div>
            <div class="small">Tidak ada bahan baku di bawah stok minimum.</div>
          </div>
        <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($lowStockMaterials as $mat): ?>
              <div class="list-group-item px-2 py-3 d-flex align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-3 min-w-0">
                  <div class="mmr-emoji-avatar"><?= e($mat['icon_emoji']) ?></div>
                  <div class="min-w-0">
                    <div class="fw-bold text-truncate"><?= e($mat['name']) ?></div>
                    <div class="small text-secondary"><?= e($mat['code']) ?> &bull; Min: <?= format_number($mat['min_stock']) ?> <?= e($mat['unit']) ?></div>
                  </div>
                </div>
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2">
                  Sisa <?= format_number($mat['stock_qty']) ?> <?= e($mat['unit']) ?>
                </span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Tabel Laporan Produksi Terbaru -->
<div class="mmr-card">
  <div class="mmr-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <h5 class="fw-bold text-primary mb-0"><i class="bi bi-journal-text me-2"></i>Laporan Biaya Produksi Terbaru</h5>
      <div class="small text-secondary">Daftar rencana &amp; laporan perhitungan HPP terbaru</div>
    </div>
    <a href="<?= e(app_url('productions.php')) ?>" class="btn btn-sm btn-primary">Kelola Semua Laporan</a>
  </div>
  <div class="table-responsive">
    <table class="table mmr-table align-middle">
      <thead>
        <tr>
          <th>Kode &amp; Periode</th>
          <th>Produk Cemilan</th>
          <th class="text-end">Jumlah</th>
          <th class="text-end">Total Biaya</th>
          <th class="text-end">HPP / Unit</th>
          <th>Status Persetujuan</th>
          <th class="text-end">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($recentBatches)): ?>
          <tr>
            <td colspan="7" class="text-center py-5 text-secondary">Belum ada data produksi. Klik <strong>Hitung Produksi Baru</strong> untuk memulai.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($recentBatches as $b): ?>
            <tr>
              <td>
                <div class="fw-bold text-primary"><?= e($b['batch_code']) ?></div>
                <div class="small text-secondary"><?= e($b['production_period']) ?> &bull; <?= e(indo_date($b['production_date'])) ?></div>
              </td>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <span class="mmr-emoji-avatar"><?= e($b['icon_emoji']) ?></span>
                  <div>
                    <div class="fw-bold"><?= e($b['product_name']) ?></div>
                    <div class="small text-secondary"><?= e($b['product_code']) ?></div>
                  </div>
                </div>
              </td>
              <td class="text-end tabular-nums fw-semibold"><?= format_number($b['quantity_produced'], 0) ?> <?= e($b['product_unit']) ?></td>
              <td class="text-end tabular-nums fw-bold"><?= e(rupiah($b['total_production_cost'])) ?></td>
              <td class="text-end tabular-nums fw-bold text-primary"><?= e(rupiah($b['hpp_per_unit'])) ?></td>
              <td><?= status_badge($b['approval_status']) ?></td>
              <td class="text-end text-nowrap">
                <a href="<?= e(app_url('production_detail.php?id=' . (int)$b['id'])) ?>" class="btn btn-sm btn-outline-primary">
                  <i class="bi bi-eye me-1"></i>Detail
                </a>
                <a href="<?= e(app_url('print_report.php?id=' . (int)$b['id'])) ?>" target="_blank" class="btn btn-sm btn-light border">
                  <i class="bi bi-printer"></i>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php
$trendLabels = [];
$trendMat = [];
$trendLab = [];
$trendOvh = [];
foreach ($trendRows as $r) {
    $trendLabels[] = $r['product_name'] . ' (' . date('d/m', strtotime($r['production_date'])) . ')';
    $trendMat[] = (float)$r['total_material_cost'];
    $trendLab[] = (float)$r['total_labor_cost'];
    $trendOvh[] = (float)$r['total_overhead_cost'];
}

$compLabels = [];
$compHpp = [];
$compSell = [];
foreach ($productComparisons as $pc) {
    $compLabels[] = $pc['icon_emoji'] . ' ' . $pc['name'];
    $compHpp[] = round((float)$pc['avg_hpp'], 0);
    $compSell[] = round((float)$pc['selling_price'], 0);
}

$extraScripts = '<script>
document.addEventListener("DOMContentLoaded", function() {
  if (typeof Chart === "undefined") return;

  Chart.defaults.font.family = "\'Plus Jakarta Sans\', \'Segoe UI\', sans-serif";
  Chart.defaults.font.size = 13;
  Chart.defaults.color = "#334155";

  const rupiahFmt = (val) => "Rp " + Math.round(val).toString().replace(/\\B(?=(\\d{3})+(?!\\d))/g, ".");

  // 1. Stacked Bar Chart Biaya per Batch
  const ctx1 = document.getElementById("batchCostChart");
  if (ctx1) {
    new Chart(ctx1, {
      type: "bar",
      data: {
        labels: ' . json_encode($trendLabels) . ',
        datasets: [
          {
            label: "Bahan Baku",
            data: ' . json_encode($trendMat) . ',
            backgroundColor: "#1d4ed8",
            borderRadius: 6
          },
          {
            label: "Tenaga Kerja",
            data: ' . json_encode($trendLab) . ',
            backgroundColor: "#3b82f6",
            borderRadius: 6
          },
          {
            label: "Overhead Pabrik",
            data: ' . json_encode($trendOvh) . ',
            backgroundColor: "#93c5fd",
            borderRadius: 6
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: "top", labels: { usePointStyle: true, padding: 16 } },
          tooltip: {
            callbacks: {
              label: (ctx) => ctx.dataset.label + ": " + rupiahFmt(ctx.parsed.y)
            }
          }
        },
        scales: {
          x: { stacked: true, grid: { display: false } },
          y: {
            stacked: true,
            beginAtZero: true,
            ticks: { callback: (v) => rupiahFmt(v) },
            grid: { color: "#e2e8f0" }
          }
        }
      }
    });
  }

  // 2. Doughnut Komposisi Biaya
  const ctx2 = document.getElementById("compositionChart");
  if (ctx2) {
    new Chart(ctx2, {
      type: "doughnut",
      data: {
        labels: ["Bahan Baku Langsung", "Tenaga Kerja Langsung", "Overhead Pabrik"],
        datasets: [{
          data: [' . (float)$kpi['sum_material_cost'] . ', ' . (float)$kpi['sum_labor_cost'] . ', ' . (float)$kpi['sum_overhead_cost'] . '],
          backgroundColor: ["#1d4ed8", "#3b82f6", "#93c5fd"],
          borderColor: "#ffffff",
          borderWidth: 3,
          hoverOffset: 6
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: "64%",
        plugins: {
          legend: { display: false },
          tooltip: {
            callbacks: {
              label: (ctx) => {
                const total = ctx.dataset.data.reduce((a, b) => a + b, 0) || 1;
                const pct = ((ctx.parsed / total) * 100).toFixed(1);
                return ctx.label + ": " + rupiahFmt(ctx.parsed) + " (" + pct + "%)";
              }
            }
          }
        }
      }
    });
  }

  // 3. Horizontal Bar HPP vs Harga Jual
  const ctx3 = document.getElementById("productHppChart");
  if (ctx3) {
    new Chart(ctx3, {
      type: "bar",
      data: {
        labels: ' . json_encode($compLabels) . ',
        datasets: [
          {
            label: "Rata-rata HPP / Unit",
            data: ' . json_encode($compHpp) . ',
            backgroundColor: "#1d4ed8",
            borderRadius: 6
          },
          {
            label: "Harga Jual / Unit",
            data: ' . json_encode($compSell) . ',
            backgroundColor: "#60a5fa",
            borderRadius: 6
          }
        ]
      },
      options: {
        indexAxis: "y",
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: "top", labels: { usePointStyle: true } },
          tooltip: {
            callbacks: {
              label: (ctx) => ctx.dataset.label + ": " + rupiahFmt(ctx.parsed.x)
            }
          }
        },
        scales: {
          x: {
            beginAtZero: true,
            ticks: { callback: (v) => rupiahFmt(v) },
            grid: { color: "#e2e8f0" }
          },
          y: { grid: { display: false } }
        }
      }
    });
  }
});
</script>';

include __DIR__ . '/includes/layout_footer.php';
?>
