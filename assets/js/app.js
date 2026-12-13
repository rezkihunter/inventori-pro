// Inventori Pro — interaksi UI kecil (sidebar mobile, konfirmasi, editor baris item, cek stok AJAX)
(function () {
  'use strict';

  // Sidebar mobile
  var sidebar = document.getElementById('sidebar');
  var backdrop = document.getElementById('sidebarBackdrop');
  function toggleSidebar(open) {
    if (!sidebar) return;
    sidebar.classList.toggle('open', open);
    if (backdrop) backdrop.classList.toggle('show', open);
  }
  var t = document.getElementById('sidebarToggle');
  var c = document.getElementById('sidebarClose');
  if (t) t.addEventListener('click', function () { toggleSidebar(true); });
  if (c) c.addEventListener('click', function () { toggleSidebar(false); });
  if (backdrop) backdrop.addEventListener('click', function () { toggleSidebar(false); });

  // Toast hilang otomatis
  var toast = document.getElementById('toast');
  if (toast) setTimeout(function () { toast.style.opacity = '0'; toast.style.transition = 'opacity .4s'; setTimeout(function () { toast.remove(); }, 420); }, 5200);

  // Konfirmasi hapus / aksi destruktif
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (ev) {
      if (!window.confirm(el.getAttribute('data-confirm') || 'Yakin melanjutkan?')) ev.preventDefault();
    });
  });

  function fmtRp(n) {
    return 'Rp ' + Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  // Editor baris item (PO, transfer, barang masuk/keluar): tambah/hapus baris + subtotal PO
  var editor = document.getElementById('itemsEditor');
  if (editor) {
    var addBtn = document.getElementById('addItemRow');
    var template = document.getElementById('itemRowTemplate');
    var grand = document.getElementById('grandTotal');

    function renumber() {
      var rows = editor.querySelectorAll('.item-row');
      rows.forEach(function (row, i) {
        var idx = row.querySelector('.row-index');
        if (idx) idx.textContent = (i + 1) + '.';
        var rm = row.querySelector('.item-remove');
        if (rm) rm.disabled = rows.length <= 1;
      });
      calcGrand();
    }
    function calcGrand() {
      if (!grand) return;
      var total = 0;
      editor.querySelectorAll('.item-row').forEach(function (row) {
        var qty = parseFloat((row.querySelector('[name$="[qty]"]') || {}).value) || 0;
        var price = parseFloat((row.querySelector('[name$="[price]"]') || {}).value) || 0;
        var sub = row.querySelector('.row-subtotal');
        if (sub) sub.textContent = fmtRp(qty * price);
        total += qty * price;
      });
      grand.textContent = fmtRp(total);
    }
    editor.addEventListener('click', function (ev) {
      var btn = ev.target.closest('.item-remove');
      if (btn && !btn.disabled) {
        btn.closest('.item-row').remove();
        renumber();
      }
    });
    editor.addEventListener('input', calcGrand);
    if (addBtn && template) {
      addBtn.addEventListener('click', function () {
        var clone = template.content.cloneNode(true);
        editor.appendChild(clone);
        renumber();
      });
    }
    renumber();
  }

  // Info stok tersedia saat memilih produk+gudang pada form barang masuk/keluar (AJAX)
  var stockInfo = document.getElementById('stockInfo');
  var prodSel = document.getElementById('productSelect');
  var whSel = document.getElementById('warehouseSelect');
  function refreshStockInfo() {
    if (!stockInfo || !prodSel || !whSel || !prodSel.value || !whSel.value) return;
    stockInfo.textContent = 'memuat stok…';
    fetch('index.php?page=api&action=stock&product_id=' + encodeURIComponent(prodSel.value) + '&warehouse_id=' + encodeURIComponent(whSel.value), { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d && d.ok) {
          stockInfo.innerHTML = 'Stok di gudang ini: <strong>' + d.qty + ' ' + d.unit + '</strong>' +
            (d.track_expiry ? ' · batch/kedaluwarsa akan dicatat pada kartu stok' : '') +
            (d.qty_num !== undefined && d.qty_num <= d.reorder_point && d.reorder_point > 0 ? ' · <span style="color:#d97706;font-weight:700">di bawah titik pesan ulang (' + d.reorder_point + ')</span>' : '');
        } else {
          stockInfo.textContent = '';
        }
      })
      .catch(function () { stockInfo.textContent = ''; });
  }
  if (prodSel && whSel) {
    prodSel.addEventListener('change', refreshStockInfo);
    whSel.addEventListener('change', refreshStockInfo);
    refreshStockInfo();
  }
})();
