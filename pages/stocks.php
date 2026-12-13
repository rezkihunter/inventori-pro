<?php
declare(strict_types=1);
$pdo = db();

$warehouses = $pdo->query("SELECT * FROM warehouses ORDER BY name ASC")->fetchAll();
$categories = $pdo->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll();
$q = get_str('q');
$catId = (int)($_GET['kategori'] ?? 0);
$whFilter = (int)($_GET['gudang'] ?? 0);

// Ekspor matriks stok CSV
if (get_str('export') === '1') {
    $headers = ['SKU', 'Produk', 'Kategori'];
    foreach ($warehouses as $w) $headers[] = $w['code'];
    $headers[] = 'Total';
    $headers[] = 'Nilai Persediaan (Rp)';
    $sql = "SELECT p.sku,p.name,c.name AS cat,p.buy_price FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE p.aktif=1 ORDER BY p.name ASC";
    $rowsOut = [];
    $stMap = [];
    foreach ($pdo->query("SELECT product_id,warehouse_id,qty FROM stocks") as $s) $stMap[$s['product_id']][$s['warehouse_id']] = (float)$s['qty'];
    foreach ($pdo->query($sql) as $p) {
        $row = [$p['sku'], $p['name'], $p['cat'] ?? ''];
        $total = 0;
        foreach ($warehouses as $w) { $v = $stMap[$p['id']][$w['id']] ?? 0; $row[] = $v; $total += $v; }
        $row[] = $total;
        $row[] = $total * (float)$p['buy_price'];
        $rowsOut[] = $row;
    }
    export_csv('stok-per-gudang-' . date('Ymd-His') . '.csv', $headers, $rowsOut);
}

$where = ['p.aktif=1'];
$params = [];
if ($q !== '') { $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)'; $params = array_merge($params, ['%' . $q . '%', '%' . $q . '%', '%' . $q . '%']); }
if ($catId > 0) { $where[] = 'p.category_id=?'; $params[] = $catId; }
$whereSql = implode(' AND ', $where);
$st = $pdo->prepare("SELECT p.*, c.name AS cat_name, u.symbol AS unit_symbol, COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.product_id=p.id),0) AS total_qty FROM products p LEFT JOIN categories c ON c.id=p.category_id LEFT JOIN units u ON u.id=p.unit_id WHERE $whereSql ORDER BY p.name ASC");
$st->execute($params);
$products = $st->fetchAll();

$stockMap = [];
foreach ($pdo->query("SELECT product_id,warehouse_id,qty FROM stocks") as $s) {
    $stockMap[$s['product_id']][$s['warehouse_id']] = (float)$s['qty'];
}
$whTotals = [];
$whValues = [];
foreach ($warehouses as $w) {
    $whTotals[$w['id']] = 0; $whValues[$w['id']] = 0;
}
foreach ($stockMap as $pid => $perWh) {
    foreach ($perWh as $wid => $qty) {
        $whTotals[$wid] = ($whTotals[$wid] ?? 0) + $qty;
    }
}
foreach ($pdo->query("SELECT s.warehouse_id, SUM(s.qty*p.buy_price) AS val FROM stocks s JOIN products p ON p.id=s.product_id GROUP BY s.warehouse_id") as $r) {
    $whValues[$r['warehouse_id']] = (float)$r['val'];
}
$batches = $pdo->query("SELECT b.*, p.name AS prod_name, p.sku, w.code AS wh_code, u.symbol AS unit_symbol FROM stock_batches b JOIN products p ON p.id=b.product_id JOIN warehouses w ON w.id=b.warehouse_id LEFT JOIN units u ON u.id=p.unit_id WHERE b.qty>0 ORDER BY (b.expiry_date IS NULL), b.expiry_date ASC, p.name ASC LIMIT 200")->fetchAll();

page_head('Stok per Gudang', 'Kuantitas setiap produk pada setiap lokasi penyimpanan, nilai persediaan per gudang, dan posisi batch/kedaluwarsa (FEFO).',
    '<a class="btn btn-outline" href="index.php?page=stocks&export=1">⇩ Ekspor CSV</a>' .
    (can(['admin','manager','operator']) ? '<a class="btn btn-primary" href="index.php?page=stock_in">+ Barang Masuk</a>' : ''));
?>

<?php if ($warehouses) : ?>
<div class="grid-3 mb">
  <?php foreach ($warehouses as $w) : ?>
    <div class="card kpi" style="margin-bottom:0">
      <span class="kpi-icon teal"><?= icon('warehouse') ?></span>
      <div>
        <div class="kpi-label"><?= e($w['code']) ?> · <?= e($w['name']) ?></div>
        <div class="kpi-value" style="font-size:19px"><?= fmt_qty((float)($whTotals[$w['id']] ?? 0)) ?> <small class="muted" style="font-size:12px">unit tercampur semua satuan</small></div>
        <div class="kpi-note">Nilai <?= e(rp((float)($whValues[$w['id']] ?? 0))) ?><?= empty($w['aktif']) ? ' · <span style="color:var(--red)">nonaktif</span>' : '' ?></div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<form class="filters" method="get" action="index.php">
  <input type="hidden" name="page" value="stocks">
  <div class="field grow"><label for="q">Cari produk / SKU / barcode</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Ketik kata kunci…"></div>
  <div class="field"><label for="kategori">Kategori</label>
    <select id="kategori" name="kategori"><option value="0">Semua</option>
    <?php foreach ($categories as $c) : ?><option value="<?= (int)$c['id'] ?>"<?= $catId === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
    </select></div>
  <button class="btn btn-primary" type="submit">Tampilkan</button>
  <?php if ($q || $catId) : ?><a class="btn btn-outline" href="index.php?page=stocks">Reset</a><?php endif; ?>
</form>

<section class="card">
  <h3>Matriks Stok</h3>
  <p class="card-sub">Sel kosong berarti tidak ada stok produk tersebut di gudang itu. Klik produk untuk melihat kartu stoknya.</p>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Produk</th><?php foreach ($warehouses as $w) : ?><th class="num"><?= e($w['code']) ?></th><?php endforeach; ?><th class="num">Total</th><th class="num">Nilai (Harga Beli)</th><th class="center">Status</th></tr></thead>
      <tbody>
      <?php if (!$products) : ?><tr><td colspan="20"><div class="empty">Tidak ada produk yang cocok dengan filter.</div></td></tr><?php endif; ?>
      <?php foreach ($products as $p) : ?>
        <?php $tq = (float)$p['total_qty']; ?>
        <tr>
          <td><a href="index.php?page=movements&product_id=<?= (int)$p['id'] ?>"><strong><?= e($p['name']) ?></strong></a><br><small class="muted"><?= e($p['sku']) ?> · <?= e($p['cat_name'] ?? '-') ?></small></td>
          <?php foreach ($warehouses as $w) : $v = $stockMap[$p['id']][$w['id']] ?? 0; ?>
            <td class="num"<?= $whFilter === (int)$w['id'] ? ' style="background:#f0fdfa;font-weight:700"' : '' ?>><?= $v != 0 ? fmt_qty((float)$v) . ' ' . e($p['unit_symbol'] ?? '') : '<span class="muted">0</span>' ?></td>
          <?php endforeach; ?>
          <td class="num"><strong><?= fmt_qty($tq) ?></strong> <?= e($p['unit_symbol'] ?? '') ?></td>
          <td class="num"><?= e(rp($tq * (float)$p['buy_price'])) ?></td>
          <td class="center"><?php if ($tq <= 0) : ?><span class="badge" style="--badge:#dc2626">Kosong</span><?php elseif ((float)$p['reorder_point'] > 0 && $tq <= (float)$p['reorder_point']) : ?><span class="badge" style="--badge:#d97706">Pesan Ulang</span><?php elseif ((float)$p['min_stock'] > 0 && $tq <= (float)$p['min_stock']) : ?><span class="badge" style="--badge:#d97706">Rendah</span><?php else : ?><span class="badge" style="--badge:#059669">Aman</span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="card">
  <h3>Posisi Batch &amp; Kedaluwarsa</h3>
  <p class="card-sub">Batch dengan sisa &gt; 0, diurutkan yang paling dulu kedaluwarsa (FEFO). Barang keluar mengurangi batch yang paling dulu kedaluwarsa terlebih dahulu.</p>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Produk</th><th>SKU</th><th>Gudang</th><th>Batch</th><th>Kedaluwarsa</th><th class="num">Sisa Qty</th><th class="center">Status</th></tr></thead>
      <tbody>
      <?php if (!$batches) : ?><tr><td colspan="7"><div class="empty">Belum ada catatan batch. Aktifkan “Lacak batch/kedaluwarsa” pada produk lalu catat pada Barang Masuk.</div></td></tr><?php endif; ?>
      <?php foreach ($batches as $b) : ?>
        <?php $exp = $b['expiry_date']; $days = $exp ? (int)((strtotime($exp) - strtotime(date('Y-m-d'))) / 86400) : null; ?>
        <tr>
          <td><strong><?= e($b['prod_name']) ?></strong></td><td><?= e($b['sku']) ?></td><td><?= e($b['wh_code']) ?></td>
          <td><?= e($b['batch_no'] ?: '—') ?></td><td><?= e(fmt_date($exp)) ?></td>
          <td class="num"><?= fmt_qty((float)$b['qty']) ?> <?= e($b['unit_symbol'] ?? '') ?></td>
          <td class="center"><?php if ($days !== null && $days < 0) : ?><span class="badge" style="--badge:#dc2626">Lewat <?= abs($days) ?> hari</span><?php elseif ($days !== null && $days <= 30) : ?><span class="badge" style="--badge:#d97706">Sisa <?= $days ?> hari</span><?php elseif ($days !== null) : ?><span class="badge" style="--badge:#059669">Aman</span><?php else : ?><span class="badge badge-plain">Tanpa exp.</span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
