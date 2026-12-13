<?php
declare(strict_types=1);
$pdo = db();
$canWrite = can(['admin', 'manager', 'operator']);

$idsRaw = $_GET['ids'] ?? [];
$ids = [];
if (is_array($idsRaw)) {
    foreach ($idsRaw as $v) { if (is_numeric($v) && (int)$v > 0) $ids[] = (int)$v; }
}
$copies = max(1, min(20, (int)($_GET['copies'] ?? 1)));

// ===== Mode cetak =====
if (isset($_GET['print'])) {
    if (!$ids) {
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Label Barcode</title><style>body{font-family:system-ui,Arial;padding:30px}</style></head><body><h2>Belum ada produk dipilih.</h2><p>Kembali ke halaman Label Barcode, centang produk, lalu klik Cetak.</p><button onclick="window.close()">Tutup</button></body></html>';
        exit;
    }
    $place = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT p.*, c.name AS cat_name FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE p.id IN ($place) ORDER BY p.name ASC");
    $st->execute($ids);
    $prods = $st->fetchAll();
    ?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><title>Label Barcode — <?= e(setting('company_name', APP_NAME)) ?></title>
<style>
body{font-family:Arial,sans-serif;margin:18px;color:#111}
.sheet{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}
.label{border:1.5px dashed #94a3b8;border-radius:10px;padding:12px;text-align:center;page-break-inside:avoid}
.label .comp{font-size:10px;letter-spacing:.08em;text-transform:uppercase;color:#0f766e;font-weight:bold}
.label .name{font-weight:bold;font-size:13px;margin:4px 0 2px;line-height:1.3}
.label .sku{font-size:11px;color:#475569;letter-spacing:.06em}
.label svg{margin:7px auto 2px;max-width:100%;height:auto}
.label .code{font-size:11px;letter-spacing:.14em;font-family:monospace}
.label .price{font-size:12px;font-weight:bold;margin-top:4px}
.label .cat{font-size:10.5px;color:#64748b}
.no-print{margin-bottom:14px}
.no-print button{padding:9px 16px;border-radius:8px;border:1px solid #cbd5e1;background:#0f766e;color:#fff;font-weight:bold;cursor:pointer}
.no-print button.ghost{background:#fff;color:#111}
@media print{body{margin:8px}.no-print{display:none}.sheet{grid-template-columns:repeat(3,1fr)}}
@media screen and (max-width:700px){.sheet{grid-template-columns:repeat(2,1fr)}}
</style></head>
<body>
<div class="no-print"><button onclick="window.print()">⎙ Cetak Label</button> <button class="ghost" onclick="window.close()">Tutup</button> <span style="color:#64748b;font-size:13px">Atur printer ke kertas label / A4 sesuai kebutuhan. <?= count($prods) ?> produk × <?= $copies ?> salinan.</span></div>
<div class="sheet">
<?php foreach ($prods as $p) : for ($i = 0; $i < $copies; $i++) : $codeText = !empty($p['barcode']) ? $p['barcode'] : $p['sku']; ?>
  <div class="label">
    <div class="comp"><?= e(setting('company_name', APP_NAME)) ?></div>
    <div class="name"><?= e($p['name']) ?></div>
    <div class="cat"><?= e($p['cat_name'] ?? '') ?></div>
    <?= barcode39_svg((string)$codeText, 42, 2.0) ?>
    <div class="code"><?= e($codeText) ?></div>
    <div class="sku">SKU: <?= e($p['sku']) ?></div>
    <?php if ((float)$p['sell_price'] > 0) : ?><div class="price"><?= e(rp((float)$p['sell_price'])) ?></div><?php endif; ?>
  </div>
<?php endfor; endforeach; ?>
</div>
</body></html>
    <?php
    exit;
}

// ===== Halaman pilih produk =====
$q = get_str('q');
$where = ['p.aktif=1'];
$params = [];
if ($q !== '') { $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)'; $params = ['%' . $q . '%', '%' . $q . '%', '%' . $q . '%']; }
$whereSql = implode(' AND ', $where);
$st = $pdo->prepare("SELECT p.*, COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.product_id=p.id),0) AS total_qty FROM products p WHERE $whereSql ORDER BY p.name ASC LIMIT 300");
$st->execute($params);
$prods = $st->fetchAll();

page_head('Label Barcode', 'Cetak label bergambar barcode (Code-39) untuk ditempel pada produk/rak — pindai langsung dari halaman daftar produk atau pilih di sini.');
?>
<section class="card">
  <form method="get" action="index.php" target="_blank" id="labelForm">
    <input type="hidden" name="page" value="labels">
    <input type="hidden" name="print" value="1">
    <div class="flex mb">
      <div class="field" style="width:150px"><label for="copies">Salinan per produk</label><input type="number" id="copies" name="copies" min="1" max="20" value="<?= $copies ?>"></div>
      <div><strong id="selectedCount">0 produk dipilih</strong><div class="help">Centang produk di bawah, atur salinan, lalu cetak.</div></div>
      <span style="margin-left:auto" class="flex">
        <button type="button" class="btn btn-outline btn-sm" id="selectVisible">Pilih yang Tampil</button>
        <button type="button" class="btn btn-outline btn-sm" id="clearSelected">Bersihkan</button>
        <button type="submit" class="btn btn-primary">⎙ Cetak Label</button>
      </span>
    </div>
  </form>

  <div class="table-wrap">
    <table><thead><tr><th class="center" style="width:46px">Pilih</th><th>Produk</th><th>Barcode yang Dicetak</th><th class="num">Total Stok</th><th class="num">Harga Jual</th></tr></thead><tbody>
    <?php if (!$prods) : ?><tr><td colspan="5"><div class="empty">Tidak ada produk aktif yang cocok.</div></td></tr><?php endif; ?>
    <?php foreach ($prods as $p) : $checked = in_array((int)$p['id'], $ids, true); ?>
      <tr>
        <td class="center"><input type="checkbox" class="label-check" form="labelForm" name="ids[]" value="<?= (int)$p['id'] ?>" style="width:17px;height:17px" <?= $checked ? 'checked' : '' ?> aria-label="Pilih <?= e($p['name']) ?>"></td>
        <td><strong><?= e($p['name']) ?></strong><br><small class="muted">SKU <?= e($p['sku']) ?></small></td>
        <td><code style="font-size:12.5px"><?= e(!empty($p['barcode']) ? $p['barcode'] : $p['sku']) ?></code><br><span class="muted small"><?= !empty($p['barcode']) ? 'dari kolom barcode' : 'fallback ke SKU' ?></span></td>
        <td class="num"><?= fmt_qty((float)$p['total_qty']) ?></td>
        <td class="num"><?= (float)$p['sell_price'] > 0 ? e(rp((float)$p['sell_price'])) : '<span class="muted">—</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table>
  </div>
  <p class="small muted mt">Tips: gunakan pencarian di topbar atau menu Produk (kolom Label) untuk mencetak label satu produk dengan cepat. Scanner umum (termasuk kamera HP) dapat membaca barcode Code-39.</p>
</section>
<script>
  var checks = document.querySelectorAll('.label-check');
  var counter = document.getElementById('selectedCount');
  function upd() { var n = document.querySelectorAll('.label-check:checked').length; if (counter) counter.textContent = n + ' produk dipilih'; }
  checks.forEach(function (c) { c.addEventListener('change', upd); });
  var sv = document.getElementById('selectVisible');
  if (sv) sv.addEventListener('click', function () { checks.forEach(function (c) { c.checked = true; }); upd(); });
  var cl = document.getElementById('clearSelected');
  if (cl) cl.addEventListener('click', function () { checks.forEach(function (c) { c.checked = false; }); upd(); });
  var lf = document.getElementById('labelForm');
  if (lf) lf.addEventListener('submit', function (ev) {
    if (!document.querySelectorAll('.label-check:checked').length) { ev.preventDefault(); alert('Pilih minimal satu produk terlebih dahulu.'); }
  });
  upd();
</script>
