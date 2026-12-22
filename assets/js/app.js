/**
 * JavaScript Interaktif Aplikasi MIMORII
 */

document.addEventListener('DOMContentLoaded', function () {
  // Toggle Sidebar di layar kecil
  const sidebar = document.getElementById('mmrSidebar');
  const backdrop = document.getElementById('mmrBackdrop');
  const toggleBtn = document.getElementById('sidebarToggleBtn');

  function toggleSidebar(open) {
    if (!sidebar || !backdrop) return;
    if (open) {
      sidebar.classList.add('show');
      backdrop.classList.add('show');
    } else {
      sidebar.classList.remove('show');
      backdrop.classList.remove('show');
    }
  }

  if (toggleBtn) {
    toggleBtn.addEventListener('click', function () {
      const isOpen = sidebar.classList.contains('show');
      toggleSidebar(!isOpen);
    });
  }
  if (backdrop) {
    backdrop.addEventListener('click', function () {
      toggleSidebar(false);
    });
  }

  // Emoji Picker Delegated Click
  document.addEventListener('click', function (e) {
    const btn = e.target.closest('.emoji-choice-btn');
    if (!btn) return;
    const container = btn.closest('.emoji-picker-wrapper');
    if (!container) return;
    const input = container.querySelector('.emoji-target-input');
    const preview = container.querySelector('.emoji-preview-box');
    const emoji = btn.getAttribute('data-emoji') || '🍪';

    container.querySelectorAll('.emoji-choice-btn').forEach(function (b) {
      b.classList.remove('selected');
    });
    btn.classList.add('selected');
    if (input) input.value = emoji;
    if (preview) preview.textContent = emoji;
  });

  // Konfirmasi Soft Delete Global Modal
  const deleteModalEl = document.getElementById('confirmSoftDeleteModal');
  if (deleteModalEl) {
    deleteModalEl.addEventListener('show.bs.modal', function (event) {
      const button = event.relatedTarget;
      if (!button) return;
      const itemId = button.getAttribute('data-id') || '';
      const itemName = button.getAttribute('data-name') || 'data ini';
      const actionInput = deleteModalEl.querySelector('#softDeleteIdInput');
      const nameLabel = deleteModalEl.querySelector('#softDeleteNameLabel');
      if (actionInput) actionInput.value = itemId;
      if (nameLabel) nameLabel.textContent = itemName;
    });
  }
});

/**
 * Helper Format Rupiah di JavaScript
 */
function formatRupiahJS(amount) {
  const num = Number(amount) || 0;
  const sign = num < 0 ? '-Rp ' : 'Rp ';
  const abs = Math.round(Math.abs(num));
  return sign + abs.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

function escapeHtmlJS(str) {
  const div = document.createElement('div');
  div.textContent = str == null ? '' : String(str);
  return div.innerHTML;
}
