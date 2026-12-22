    </main>

    <footer class="px-4 py-3 border-top bg-white text-secondary small d-flex flex-wrap justify-content-between align-items-center gap-2 no-print">
      <div>&copy; <?= date('Y') ?> <strong><?= e($settings['store_name']) ?></strong> &mdash; Sistem Pengelolaan &amp; Perhitungan Biaya Produksi.</div>
      <div>Versi <?= e(APP_VERSION) ?> &bull; Tema Putih &amp; Biru</div>
    </footer>
  </div>
</div>

<!-- Modal Konfirmasi Soft Delete Universal -->
<div class="modal fade" id="confirmSoftDeleteModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow rounded-4">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold text-danger"><i class="bi bi-trash3 me-2"></i>Konfirmasi Penghapusan Data</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <form method="POST" id="confirmSoftDeleteForm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="soft_delete">
        <input type="hidden" name="id" id="softDeleteIdInput" value="">
        <div class="modal-body py-3">
          <p class="mb-2 fs-6">Apakah Anda yakin ingin menghapus <strong id="softDeleteNameLabel" class="text-dark">data ini</strong>?</p>
          <div class="alert alert-info border-0 bg-primary-subtle text-primary-emphasis small mb-0 rounded-3">
            <i class="bi bi-shield-check me-1"></i>
            <strong>Keamanan Soft Delete:</strong> Data tidak hilang permanen dari database. Tanggal, jam, dan nama penghapus akan dicatat, dan Admin dapat memulihkannya melalui menu <strong>Riwayat Penghapusan</strong>.
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-danger"><i class="bi bi-trash3 me-1"></i>Ya, Hapus Data</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script src="<?= e(app_url('assets/js/app.js')) ?>"></script>
<?php if (!empty($extraScripts)): ?>
  <?= $extraScripts ?>
<?php endif; ?>
</body>
</html>
