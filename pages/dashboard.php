<?php
declare(strict_types=1);
$pdo = db();

$totalProduk = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE aktif=1")->fetchColumn();
$totalStokUnit = (float)$pdo->query("SELECT COALESCE(SUM(qty),0) FROM stocks")->fetchColumn();
$nilaiPersediaan = (float)$pdo->query("SELECT COALESCE(SUM(s.qty*p.buy_price),0) FROM stocks s JOIN products p ON p.id=s.product_id WHERE s.qty>0")->fetchColumn();
$lowStockRows = $pdo->query("SELECT p.id,p.sku,p.name,p.reorder_point,p.min_stock,u.symbol,COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.product_id=p.id),0) AS total_qty
                             FROM products p LEFT JOIN units u ON u.id=p.unit_id
                             WHERE p.aktif=1 AND p.reorder_point>0 AND COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.product_id=p.id),0) <= p.reorder_point
                             ORDER BY (COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.product_id=p.id),0) - p.reorder_point) ASC LIMIT 50")->fetchAll();
$lowCount = count($lowStockRows);
$emptyCount = (int)$pdo->query("SELECT COUNT(*) FROM products p WHERE p.aktif=1 AND COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.product_id=p.id),0) <= 0")->fetchColumn();
$expirySoon = $pdo->query("SELECT b.batch_no,b.expiry_date,b.qty,w.name AS wh_name,p.name AS prod_name,p.sku FROM stock_batches b JOIN products p ON p.id=b.product_id JOIN warehouses w ON w.id=b.warehouse_id WHERE b.qty>0 AND b.expiry_date IS NOT NULL AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) ORDER BY b.expiry_date ASC LIMIT 50")->fetchAll();
$expiredCount = (int)$pdo->query("SELECT COUNT(*) FROM stock_batches WHERE qty>0 AND expiry_date IS NOT NULL AND expiry_date < CURDATE()")->fetchColumn();
$poOpen = (int)$pdo->query("SELECT COUNT(*) FROM purchase_orders WHERE status IN ('ordered','partial')")->fetchColumn();
$movMonth = $pdo->query("SELECT COUNT(*) AS c, COALESCE(SUM(CASE WHEN qty_change>0 THEN qty_change ELSE 0 END),0) AS masuk, COALESCE(SUM(CASE WHEN qty_change<0 THEN -qty_change ELSE 0 END),0) AS keluar FROM stock_movements WHERE MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())")->fetch();

// Grafik 14 hari
$chartRows = $pdo->query("SELECT DATE(created_at) AS d, COALESCE(SUM(CASE WHEN qty_change>0 THEN qty_change ELSE 0 END),0) AS masuk, COALESCE(SUM(CASE WHEN qty_change<0 THEN -qty_change ELSE 0 END),0) AS keluar
                          FROM stock_movements WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) GROUP BY DATE(created_at)")->fetchAll();
$chartMap = [];
$chartMax = 1.0;
foreach ($chartRows as $r) {
    $chartMap[$r['d']] = $r;
    $chartMax = max($chartMax, (float)$r['masuk'], (float)$r['keluar']);
}
$chart = [];
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $chart[] = ['date' => $d, 'label' => date('d', strtotime($d)), 'masuk' => (float)($chartMap[$d]['masuk'] ?? 0), 'keluar' => (float)($chartMap[$d]['keluar'] ?? 0)];
}

$recent = $pdo->query("SELECT m.*, p.name AS prod_name, p.sku, w.code AS wh_code, u.username FROM stock_movements m JOIN products p ON p.id=m.product_id JOIN warehouses w ON w.id=m.warehouse_id LEFT JOIN users u ON u.id=m.user_id ORDER BY m.id DESC LIMIT 10")->fetchAll();
$pos = $pdo->query("SELECT po.*, s.name AS sup_name FROM purchase_orders po JOIN suppliers s ON s.id=po.supplier_id WHERE po.status IN ('ordered','partial','draft') ORDER BY po.order_date DESC LIMIT 6")->fetchAll();

$typeLabel = ['opening'=>'Stok Awal','in'=>'Masuk','out'=>'Keluar','transfer_in'=>'Transfer Masuk','transfer_out'=>'Transfer Keluar','adjustment'=>'Penyesuaian','opname'=>'Opname'];
$canWrite = can(['admin','manager','operator']);

page_head('Dashboard', 'Ringkasan persediaan ' . setting('company_name', APP_NAME) . ' — stok diperbarui real-time dari setiap transaksi.', $canWrite ? '<a class="btn btn-primary" href="index.php?page=stock_in">' . icon('in') . ' Barang Masuk</a><a class="btn btn-outline" href="index.php?page=stock_out">' . icon('out') . ' Barang Keluar</a>' : '');
?>

<div class="grid-kpi">
  <div class="card kpi" style="margin-bottom:0"><span class="kpi-icon teal"><?= icon('box') ?></span><div><div class="kpi-label">Total Produk Aktif</div><div class="kpi-value"><?= number_format($totalProduk, 0, ',', '.') ?></div><div class="kpi-note"><?= fmt_qty($totalStokUnit) ?> unit di semua gudang</div></div></div>
  <div class="card kpi" style="margin-bottom:0"><span class="kpi-icon blue"><?= icon('card') ?></span><div><div class="kpi-label">Nilai Persediaan</div><div class="kpi-value" style="font-size:20px"><?= e(rp($nilaiPersediaan)) ?></div><div class="kpi-note">Berdasarkan harga beli</div></div></div>
  <a href="index.php?page=reports&type=lowstock" class="card kpi" style="margin-bottom:0;text-decoration:none;color:inherit"><span class="kpi-icon amber"><?= icon('bell') ?></span><div><div class="kpi-label">Stok Menipis / Reorder</div><div class="kpi-value" style="color:<?= $lowCount ? 'var(--amber)' : 'inherit' ?>"><?= $lowCount ?></div><div class="kpi-note">Di bawah titik pesan ulang</div></div></a>
  <a href="index.php?page=reports&type=expiry" class="card kpi" style="margin-bottom:0;text-decoration:none;color:inherit"><span class="kpi-icon red"><?= icon('shield') ?></span><div><div class="kpi-label">Kedaluwarsa ≤30 Hari</div><div class="kpi-value" style="color:<?= $expirySoon ? 'var(--red)' : 'inherit' ?>"><?= count($expirySoon) ?></div><div class="kpi-note"><?= $expiredCount ? $expiredCount . ' batch sudah kedaluwarsa' : 'Gunakan prinsip FEFO' ?></div></div></a>
  <a href="index.php?page=purchases" class="card kpi" style="margin-bottom:0;text-decoration:none;color:inherit"><span class="kpi-icon violet"><?= icon('truck') ?></span><div><div class="kpi-label">PO Terbuka</div><div class="kpi-value"><?= $poOpen ?></div><div class="kpi-note">Menunggu penerimaan supplier</div></div></a>
  <div class="card kpi" style="margin-bottom:0"><span class="kpi-icon slate"><?= icon('swap') ?></span><div><div class="kpi-label">Mutasi Bulan Ini</div><div class="kpi-value"><?= number_format((int)$movMonth['c'], 0, ',', '.') ?></div><div class="kpi-note">Masuk <?= fmt_qty((float)$movMonth['masuk']) ?> · Keluar <?= fmt_qty((float)$movMonth['keluar']) ?></div></div></div>
</div>

<?php if ($emptyCount > 0) : ?>
  <div class="alert alert-warn">⚠ <strong><?= $emptyCount ?> produk</strong> saat ini berstok kosong di semua gudang. Lihat daftar <a href="index.php?page=reports&type=lowstock">stok menipis</a> untuk rekomendasi pemesanan ulang.</div>
<?php endif; ?>

<div class="grid-2">
  <section class="card">
    <h3>Arus Barang 14 Hari Terakhir</h3>
    <p class="card-sub">Total kuantitas masuk dan keluar per hari (semua gudang).</p>
    <div class="chart" role="img" aria-label="Grafik arus barang masuk dan keluar 14 hari terakhir">
      <?php foreach ($chart as $c) : ?>
        <div class="chart-col" title="<?= e(fmt_date($c['date'])) ?> — Masuk: <?= fmt_qty($c['masuk']) ?>, Keluar: <?= fmt_qty($c['keluar']) ?>">
          <div class="chart-bars">
            <div class="bar-in" style="height:<?= max(1, round($c['masuk'] / $chartMax * 150)) ?>px"></div>
            <div class="bar-out" style="height:<?= max(1, round($c['keluar'] / $chartMax * 150)) ?>px"></div>
          </div>
          <small><?= e($c['label']) ?></small>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="legend"><span><i style="background:#0d9488"></i>Masuk</span><span><i style="background:#d97706"></i>Keluar</span></div>
  </section>

  <section class="card">
    <h3>⚠ Perlu Diperhatikan</h3>
    <p class="card-sub">Stok menipis &amp; kedaluwarsa terdekat.</p>
    <?php if (!$lowStockRows && !$expirySoon) : ?>
      <div class="empty"><?= icon('shield') ?><p><strong>Semua aman.</strong><br>Tidak ada stok menipis maupun batch yang akan kedaluwarsa.</p></div>
    <?php else : ?>
      <ul class="list-plain">
        <?php foreach (array_slice($lowStockRows, 0, 5) as $r) : ?>
          <li><span><strong><?= e($r['name']) ?></strong><br><small class="muted"><?= e($r['sku']) ?> · sisa <?= fmt_qty((float)$r['total_qty']) ?> <?= e($r['symbol'] ?? '') ?> (min. pesan <?= fmt_qty((float)$r['reorder_point']) ?>)</small></span><a class="btn btn-sm btn-outline" href="index.php?page=products&q=<?= e(urlencode($r['sku'])) ?>">Lihat</a></li>
        <?php endforeach; ?>
        <?php foreach (array_slice($expirySoon, 0, 3) as $r) : ?>
          <li><span><strong style="color:var(--red)">Kedaluwarsa <?= e(fmt_date($r['expiry_date'])) ?></strong><br><small class="muted"><?= e($r['prod_name']) ?> · batch <?= e($r['batch_no'] ?: '-') ?> · <?= fmt_qty((float)$r['qty']) ?> di <?= e($r['wh_name']) ?></small></span></li>
        <?php endforeach; ?>
      </ul>
      <p class="mt"><a href="index.php?page=reports&type=lowstock">Lihat semua peringatan →</a></p>
    <?php endif; ?>
  </section>
</div>

<div class="grid-2">
  <section class="card">
    <div class="flex" style="justify-content:space-between"><div><h3>Mutasi Terakhir</h3><p class="card-sub" style="margin-bottom:0">10 pergerakan stok terbaru</p></div><a href="index.php?page=movements" class="btn btn-sm btn-outline">Kartu Stok</a></div>
    <div class="table-wrap mt">
      <table>
        <thead><tr><th>Waktu</th><th>Produk</th><th>Gudang</th><th class="num">Perubahan</th><th>Jenis</th></tr></thead>
        <tbody>
        <?php if (!$recent) : ?><tr><td colspan="5"><div class="empty">Belum ada mutasi stok.</div></td></tr><?php endif; ?>
        <?php foreach ($recent as $m) : ?>
          <tr>
            <td class="small muted" style="white-space:nowrap"><?= e(fmt_datetime($m['created_at'])) ?></td>
            <td><strong><?= e($m['prod_name']) ?></strong><br><small class="muted"><?= e($m['sku']) ?></small></td>
            <td><?= e($m['wh_code']) ?></td>
            <td class="num" style="font-weight:700;color:<?= (float)$m['qty_change'] >= 0 ? 'var(--primary)' : 'var(--amber)' ?>"><?= (float)$m['qty_change'] > 0 ? '+' : '' ?><?= fmt_qty((float)$m['qty_change']) ?></td>
            <td><span class="badge-plain badge"><?= e($typeLabel[$m['type']] ?? $m['type']) ?></span></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="card">
    <div class="flex" style="justify-content:space-between"><div><h3>PO Terbuka</h3><p class="card-sub" style="margin-bottom:0">Pembelian belum selesai diterima</p></div><?php if (can(['admin','manager','operator'])) : ?><a href="index.php?page=purchases&action=create" class="btn btn-sm btn-primary">+ PO Baru</a><?php endif; ?></div>
    <?php if (!$pos) : ?>
      <div class="empty"><?= icon('truck') ?><p>tidak ada PO terbuka.</p></div>
    <?php else : ?>
      <ul class="list-plain mt">
        <?php foreach ($pos as $po) : ?>
          <li><span><strong><?= e($po['code']) ?></strong> — <?= e($po['sup_name']) ?><br><small class="muted">Estimasi <?= e(fmt_date($po['expected_date'])) ?></small></span><?= status_badge($po['status']) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <div class="mt flex">
      <?php if ($canWrite) : ?>
        <a class="btn btn-outline btn-sm" href="index.php?page=transfers">Transfer Gudang</a>
        <a class="btn btn-outline btn-sm" href="index.php?page=opname">Stock Opname</a>
        <a class="btn btn-outline btn-sm" href="index.php?page=labels">Cetak Label</a>
      <?php endif; ?>
      <a class="btn btn-outline btn-sm" href="index.php?page=reports">Semua Laporan</a>
    </div>
  </section>
</div>
