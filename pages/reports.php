<?php
declare(strict_types=1);
$pdo = db();
$type = get_str('type', 'overview');
if (!in_array($type, ['overview','lowstock','valuation','flow','expiry','purchases'], true)) $type = 'overview';

$tabs = [
    'overview' => 'Ringkasan',
    'lowstock' => 'Stok Menipis & Reorder',
    'valuation' => 'Nilai Persediaan',
    'flow' => 'Arus Masuk/Keluar',
    'expiry' => 'Kedaluwarsa',
    'purchases' => 'PO Outstanding',
];
$exportUrl = 'index.php?page=reports&type=' . $type . '&export=1';

// ===== Ekspor CSV ditangani paling awal (sebelum output HTML apa pun) =====
if (get_str('export') === '1') {
    if ($type === 'overview') {
        $kat = $pdo->query("SELECT c.name, COUNT(DISTINCT p.id) AS produk, COALESCE(SUM(s.qty),0) AS qty, COALESCE(SUM(s.qty*p.buy_price),0) AS nilai FROM products p LEFT JOIN categories c ON c.id=p.category_id LEFT JOIN stocks s ON s.product_id=p.id WHERE p.aktif=1 GROUP BY c.id,c.name ORDER BY nilai DESC")->fetchAll();
        export_csv('laporan-ringkas-' . date('Ymd') . '.csv', ['Kategori', 'Jumlah Produk', 'Total Qty', 'Nilai Persediaan (Rp)'], array_map(fn($r) => [$r['name'] ?? 'Tanpa Kategori', $r['produk'], $r['qty'], $r['nilai']], $kat));
    } elseif ($type === 'lowstock') {
        $rows = $pdo->query("SELECT p.sku,p.name,u.symbol,p.min_stock,p.reorder_point,p.max_stock,p.buy_price,COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.product_id=p.id),0) AS total_qty FROM products p LEFT JOIN units u ON u.id=p.unit_id WHERE p.aktif=1 AND GREATEST(p.min_stock,p.reorder_point) > 0 AND COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.product_id=p.id),0) <= GREATEST(p.min_stock,p.reorder_point) ORDER BY p.name ASC")->fetchAll();
        $out = [];
        foreach ($rows as $r) { $sug = (float)$r['max_stock'] > 0 ? max(0, (float)$r['max_stock'] - (float)$r['total_qty']) : max(0, (float)$r['reorder_point'] - (float)$r['total_qty']); $out[] = [$r['sku'], $r['name'], $r['total_qty'], $r['symbol'] ?? '', $r['min_stock'], $r['reorder_point'], $r['max_stock'], $sug, $sug * (float)$r['buy_price']]; }
        export_csv('stok-menipis-' . date('Ymd') . '.csv', ['SKU', 'Produk', 'Stok Saat Ini', 'Satuan', 'Stok Min', 'Titik Pesan Ulang', 'Stok Maks', 'Saran Jumlah Pesan', 'Estimasi Biaya (Rp)'], $out);
    } elseif ($type === 'valuation') {
        $rows = $pdo->query("SELECT p.sku,p.name,c.name AS cat,u.symbol,p.buy_price,p.sell_price,COALESCE(SUM(s.qty),0) AS total_qty FROM products p LEFT JOIN categories c ON c.id=p.category_id LEFT JOIN units u ON u.id=p.unit_id LEFT JOIN stocks s ON s.product_id=p.id GROUP BY p.id ORDER BY p.name ASC")->fetchAll();
        export_csv('nilai-persediaan-' . date('Ymd') . '.csv', ['SKU', 'Produk', 'Kategori', 'Qty Total', 'Satuan', 'Harga Beli', 'Harga Jual', 'Nilai Persediaan'], array_map(fn($r) => [$r['sku'], $r['name'], $r['cat'] ?? '', $r['total_qty'], $r['symbol'] ?? '', $r['buy_price'], $r['sell_price'], (float)$r['total_qty'] * (float)$r['buy_price']], $rows));
    } elseif ($type === 'flow') {
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', get_str('dari', date('Y-m-01'))) ? get_str('dari', date('Y-m-01')) : date('Y-m-01');
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', get_str('sampai', date('Y-m-d'))) ? get_str('sampai', date('Y-m-d')) : date('Y-m-d');
        $st = $pdo->prepare("SELECT m.type, COUNT(*) AS cnt, COALESCE(SUM(CASE WHEN m.qty_change>0 THEN m.qty_change ELSE 0 END),0) AS masuk, COALESCE(SUM(CASE WHEN m.qty_change<0 THEN -m.qty_change ELSE 0 END),0) AS keluar FROM stock_movements m WHERE DATE(m.created_at) BETWEEN ? AND ? GROUP BY m.type ORDER BY m.type ASC");
        $st->execute([$from, $to]);
        export_csv('arus-barang-' . $from . '-' . $to . '.csv', ['Periode Dari', 'Sampai', 'Jenis Mutasi', 'Jumlah Transaksi', 'Total Masuk', 'Total Keluar'], array_map(fn($r) => [$from, $to, $r['type'], $r['cnt'], $r['masuk'], $r['keluar']], $st->fetchAll()));
    } elseif ($type === 'expiry') {
        $horizon = (int)($_GET['horizon'] ?? 30);
        if (!in_array($horizon, [7, 30, 90, 365], true)) $horizon = 30;
        $st = $pdo->prepare("SELECT p.name AS prod_name,p.sku,w.code AS wh_code,b.batch_no,b.expiry_date,b.qty FROM stock_batches b JOIN products p ON p.id=b.product_id JOIN warehouses w ON w.id=b.warehouse_id WHERE b.qty>0 AND b.expiry_date IS NOT NULL AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL ? DAY) ORDER BY b.expiry_date ASC");
        $st->execute([$horizon]);
        export_csv('kedaluwarsa-' . date('Ymd') . '.csv', ['Produk', 'SKU', 'Gudang', 'Batch', 'Kedaluwarsa', 'Sisa Qty'], array_map(fn($r) => [$r['prod_name'], $r['sku'], $r['wh_code'], $r['batch_no'], $r['expiry_date'], $r['qty']], $st->fetchAll()));
    } else { // purchases
        $rows = $pdo->query("SELECT po.*, s.name AS sup_name FROM purchase_orders po JOIN suppliers s ON s.id=po.supplier_id WHERE po.status IN ('ordered','partial') ORDER BY po.expected_date ASC")->fetchAll();
        $out = [];
        foreach ($rows as $r) {
            $st = $pdo->prepare("SELECT p.name, pi.qty, pi.received_qty FROM purchase_items pi JOIN products p ON p.id=pi.product_id WHERE pi.purchase_id=?");
            $st->execute([$r['id']]);
            $detail = [];
            foreach ($st->fetchAll() as $it) $detail[] = $it['name'] . ' (sisa ' . fmt_qty((float)$it['qty'] - (float)$it['received_qty']) . ')';
            $out[] = [$r['code'], $r['sup_name'], $r['order_date'], $r['expected_date'] ?? '', $r['status'], implode('; ', $detail)];
        }
        export_csv('po-outstanding-' . date('Ymd') . '.csv', ['Kode PO', 'Supplier', 'Tanggal PO', 'Estimasi Tiba', 'Status', 'Sisa Item'], $out);
    }
}

page_head('Laporan', 'Laporan persediaan untuk manajer gudang & akuntansi — semua dapat diekspor ke CSV.',
    '<a class="btn btn-outline" href="' . e($exportUrl) . ($type === 'flow' ? '&dari=' . e(urlencode(get_str('dari', date('Y-m-01')))) . '&sampai=' . e(urlencode(get_str('sampai', date('Y-m-d')))) : '') . ($type === 'expiry' ? '&horizon=' . (int)($_GET['horizon'] ?? 30) : '') . '">⇩ Ekspor CSV Laporan Ini</a>');

echo '<div class="flex mb" role="tablist" aria-label="Jenis laporan">';
foreach ($tabs as $k => $label) {
    $active = $type === $k;
    echo '<a class="btn ' . ($active ? 'btn-primary' : 'btn-outline') . '" href="index.php?page=reports&type=' . e($k) . '">' . e($label) . '</a>';
}
echo '</div>';

if ($type === 'overview') {
    $totalProduk = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE aktif=1")->fetchColumn();
    $nilai = (float)$pdo->query("SELECT COALESCE(SUM(s.qty*p.buy_price),0) FROM stocks s JOIN products p ON p.id=s.product_id WHERE s.qty>0")->fetchColumn();
    $nilaiJual = (float)$pdo->query("SELECT COALESCE(SUM(s.qty*p.sell_price),0) FROM stocks s JOIN products p ON p.id=s.product_id WHERE s.qty>0 AND p.sell_price>0")->fetchColumn();
    $low = (int)$pdo->query("SELECT COUNT(*) FROM products p WHERE p.aktif=1 AND COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.product_id=p.id),0) <= GREATEST(p.reorder_point,p.min_stock) AND GREATEST(p.reorder_point,p.min_stock)>0")->fetchColumn();
    $kategori = $pdo->query("SELECT c.name, COUNT(DISTINCT p.id) AS produk, COALESCE(SUM(s.qty),0) AS qty, COALESCE(SUM(s.qty*p.buy_price),0) AS nilai
                             FROM products p LEFT JOIN categories c ON c.id=p.category_id LEFT JOIN stocks s ON s.product_id=p.id
                             WHERE p.aktif=1 GROUP BY c.id,c.name ORDER BY nilai DESC")->fetchAll();
    $wh = $pdo->query("SELECT w.code,w.name,COALESCE(SUM(s.qty*p.buy_price),0) AS nilai,COALESCE(SUM(s.qty),0) AS qty FROM warehouses w LEFT JOIN stocks s ON s.warehouse_id=w.id LEFT JOIN products p ON p.id=s.product_id GROUP BY w.id,w.code,w.name ORDER BY w.name ASC")->fetchAll();
    if (get_str('export') === '1') {
        export_csv('laporan-ringkas-' . date('Ymd') . '.csv', ['Kategori', 'Jumlah Produk', 'Total Qty', 'Nilai Persediaan (Rp)'], array_map(fn($r) => [$r['name'] ?? 'Tanpa Kategori', $r['produk'], $r['qty'], $r['nilai']], $kategori));
    }
    ?>
    <div class="grid-kpi">
      <div class="card kpi" style="margin-bottom:0"><span class="kpi-icon teal"><?= icon('box') ?></span><div><div class="kpi-label">Produk Aktif</div><div class="kpi-value"><?= number_format($totalProduk, 0, ',', '.') ?></div><div class="kpi-note">SKU terdaftar &amp; aktif</div></div></div>
      <div class="card kpi" style="margin-bottom:0"><span class="kpi-icon blue"><?= icon('card') ?></span><div><div class="kpi-label">Nilai Persediaan (Harga Beli)</div><div class="kpi-value" style="font-size:20px"><?= e(rp($nilai)) ?></div><div class="kpi-note">Posisi saat ini</div></div></div>
      <div class="card kpi" style="margin-bottom:0"><span class="kpi-icon violet"><?= icon('tag') ?></span><div><div class="kpi-label">Potensi Nilai Jual</div><div class="kpi-value" style="font-size:20px"><?= e(rp($nilaiJual)) ?></div><div class="kpi-note">Bila terjual semua</div></div></div>
      <div class="card kpi" style="margin-bottom:0"><span class="kpi-icon amber"><?= icon('bell') ?></span><div><div class="kpi-label">Perlu Reorder</div><div class="kpi-value"><?= $low ?></div><div class="kpi-note">Di bawah min / titik pesan ulang</div></div></div>
    </div>
    <div class="grid-2">
      <section class="card"><h3>Nilai per Kategori</h3><p class="card-sub">Komposisi nilai persediaan menurut kategori produk.</p>
        <div class="table-wrap"><table><thead><tr><th>Kategori</th><th class="num">Produk</th><th class="num">Qty</th><th class="num">Nilai</th><th style="width:34%">% Nilai</th></tr></thead><tbody>
        <?php foreach ($kategori as $k) : $pct = $nilai > 0 ? round((float)$k['nilai'] / $nilai * 100, 1) : 0; ?>
          <tr><td><strong><?= e($k['name'] ?? 'Tanpa Kategori') ?></strong></td><td class="num"><?= (int)$k['produk'] ?></td><td class="num"><?= fmt_qty((float)$k['qty']) ?></td><td class="num"><?= e(rp((float)$k['nilai'])) ?></td>
          <td><div style="background:#f1f5f9;border-radius:99px;height:10px;overflow:hidden"><div style="width:<?= e($pct) ?>%;height:100%;background:linear-gradient(90deg,#0d9488,#14b8a6)"></div></div><small class="muted"><?= fmt_qty($pct) ?>%</small></td></tr>
        <?php endforeach; ?>
        </tbody></table></div></section>
      <section class="card"><h3>Nilai per Gudang</h3><p class="card-sub">Persediaan yang tersimpan di masing-masing lokasi.</p>
        <div class="table-wrap"><table><thead><tr><th>Gudang</th><th class="num">Qty Tercampur</th><th class="num">Nilai</th></tr></thead><tbody>
        <?php foreach ($wh as $w) : ?><tr><td><strong><?= e($w['code']) ?></strong><br><small class="muted"><?= e($w['name']) ?></small></td><td class="num"><?= fmt_qty((float)$w['qty']) ?></td><td class="num"><?= e(rp((float)$w['nilai'])) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <p class="mt small muted">Laporan detail: <a href="index.php?page=reports&type=valuation">Nilai Persediaan</a> · <a href="index.php?page=reports&type=lowstock">Reorder</a> · <a href="index.php?page=stocks">Stok per Gudang</a></p>
      </section>
    </div>
    <?php
    return;
}

if ($type === 'lowstock') {
    $sql = "SELECT p.id,p.sku,p.name,u.symbol,p.min_stock,p.reorder_point,p.max_stock,p.buy_price,COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.product_id=p.id),0) AS total_qty
            FROM products p LEFT JOIN units u ON u.id=p.unit_id
            WHERE p.aktif=1 AND GREATEST(p.min_stock,p.reorder_point) > 0 AND COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.product_id=p.id),0) <= GREATEST(p.min_stock,p.reorder_point)
            ORDER BY (COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.product_id=p.id),0) - GREATEST(p.min_stock,p.reorder_point)) ASC, p.name ASC";
    $rows = $pdo->query($sql)->fetchAll();
    if (get_str('export') === '1') {
        $out = [];
        foreach ($rows as $r) {
            $suggest = (float)$r['max_stock'] > 0 ? max(0, (float)$r['max_stock'] - (float)$r['total_qty']) : max(0, (float)$r['reorder_point'] - (float)$r['total_qty']);
            $out[] = [$r['sku'], $r['name'], $r['total_qty'], $r['symbol'] ?? '', $r['min_stock'], $r['reorder_point'], $r['max_stock'], $suggest, $suggest * (float)$r['buy_price']];
        }
        export_csv('stok-menipis-' . date('Ymd') . '.csv', ['SKU', 'Produk', 'Stok Saat Ini', 'Satuan', 'Stok Min', 'Titik Pesan Ulang', 'Stok Maks', 'Saran Jumlah Pesan', 'Estimasi Biaya (Rp)'], $out);
    }
    ?>
    <section class="card">
      <h3>Stok Menipis &amp; Rekomendasi Pesan Ulang</h3>
      <p class="card-sub">Produk yang stok totalnya sudah di bawah stok minimum atau titik pesan ulang. Saran pesan = stok maksimum − stok sekarang (atau ke titik pesan ulang bila stok maksimum belum diisi).</p>
      <div class="table-wrap"><table><thead><tr><th>Produk</th><th class="num">Stok</th><th class="num">Min / Pesan Ulang / Maks</th><th class="num">Saran Pesan</th><th class="num">Est. Biaya</th><th>Aksi</th></tr></thead><tbody>
      <?php if (!$rows) : ?><tr><td colspan="6"><div class="empty"><?= icon('shield') ?><p>Tidak ada stok menipis. Semua produk aktif berada di atas batas minimum/pesan ulangnya.</p></div></td></tr><?php endif; ?>
      <?php foreach ($rows as $r) : $suggest = (float)$r['max_stock'] > 0 ? max(0, (float)$r['max_stock'] - (float)$r['total_qty']) : max(0, (float)$r['reorder_point'] - (float)$r['total_qty']); ?>
        <tr><td><strong><?= e($r['name']) ?></strong><br><small class="muted"><?= e($r['sku']) ?></small></td>
        <td class="num" style="color:<?= (float)$r['total_qty'] <= 0 ? 'var(--red)' : 'var(--amber)' ?>;font-weight:800"><?= fmt_qty((float)$r['total_qty']) ?> <?= e($r['symbol'] ?? '') ?></td>
        <td class="num small"><?= fmt_qty((float)$r['min_stock']) ?> / <?= fmt_qty((float)$r['reorder_point']) ?> / <?= fmt_qty((float)$r['max_stock']) ?></td>
        <td class="num" style="font-weight:700"><?= fmt_qty($suggest) ?></td>
        <td class="num"><?= e(rp($suggest * (float)$r['buy_price'])) ?></td>
        <td><a class="btn btn-sm btn-outline" href="index.php?page=purchases&action=create">Buat PO</a></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php
    return;
}

if ($type === 'valuation') {
    $sql = "SELECT p.sku,p.name,c.name AS cat,u.symbol,p.buy_price,p.sell_price,COALESCE(SUM(s.qty),0) AS total_qty FROM products p
            LEFT JOIN categories c ON c.id=p.category_id LEFT JOIN units u ON u.id=p.unit_id LEFT JOIN stocks s ON s.product_id=p.id
            GROUP BY p.id ORDER BY (COALESCE(SUM(s.qty),0)*p.buy_price) DESC";
    $rows = $pdo->query($sql)->fetchAll();
    if (get_str('export') === '1') {
        $out = [];
        foreach ($rows as $r) $out[] = [$r['sku'], $r['name'], $r['cat'] ?? '', $r['total_qty'], $r['symbol'] ?? '', $r['buy_price'], $r['sell_price'], (float)$r['total_qty'] * (float)$r['buy_price']];
        export_csv('nilai-persediaan-' . date('Ymd') . '.csv', ['SKU', 'Produk', 'Kategori', 'Qty Total', 'Satuan', 'Harga Beli', 'Harga Jual', 'Nilai Persediaan'], $out);
    }
    $sumNilai = 0; foreach ($rows as $r) $sumNilai += (float)$r['total_qty'] * (float)$r['buy_price'];
    ?>
    <section class="card">
      <div class="flex" style="justify-content:space-between"><h3 style="margin:0">Valuasi Persediaan per Produk</h3><span><span class="muted small">Total nilai (harga beli):</span> <strong><?= e(rp($sumNilai)) ?></strong></span></div>
      <div class="table-wrap mt"><table><thead><tr><th>Produk</th><th>Kategori</th><th class="num">Qty</th><th class="num">Harga Beli</th><th class="num">Harga Jual</th><th class="num">Nilai Persediaan</th></tr></thead><tbody>
      <?php foreach ($rows as $r) : ?>
        <tr><td><strong><?= e($r['name']) ?></strong><br><small class="muted"><?= $r['sku'] ?></small></td><td><?= e($r['cat'] ?? '-') ?></td>
        <td class="num"><?= fmt_qty((float)$r['total_qty']) ?> <?= e($r['symbol'] ?? '') ?></td><td class="num"><?= e(rp((float)$r['buy_price'])) ?></td><td class="num"><?= e(rp((float)$r['sell_price'])) ?></td>
        <td class="num" style="font-weight:700"><?= e(rp((float)$r['total_qty'] * (float)$r['buy_price'])) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
      <p class="small muted mt">Metode valuasi: rata-rata sederhana harga beli master produk × qty. Untuk akuntansi formal, sesuaikan dengan kebijakan perusahaan (FIFO/weighted average) bersama bagian keuangan.</p>
    </section>
    <?php
    return;
}

if ($type === 'flow') {
    $from = get_str('dari', date('Y-m-01'));
    $to = get_str('sampai', date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-01');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = date('Y-m-d');
    $st = $pdo->prepare("SELECT m.type, COUNT(*) AS cnt, COALESCE(SUM(CASE WHEN m.qty_change>0 THEN m.qty_change ELSE 0 END),0) AS masuk, COALESCE(SUM(CASE WHEN m.qty_change<0 THEN -m.qty_change ELSE 0 END),0) AS keluar
                        FROM stock_movements m WHERE DATE(m.created_at) BETWEEN ? AND ? GROUP BY m.type ORDER BY m.type ASC");
    $st->execute([$from, $to]);
    $byType = $st->fetchAll();
    $st = $pdo->prepare("SELECT w.code,w.name, COALESCE(SUM(CASE WHEN m.qty_change>0 THEN m.qty_change ELSE 0 END),0) AS masuk, COALESCE(SUM(CASE WHEN m.qty_change<0 THEN -m.qty_change ELSE 0 END),0) AS keluar
                        FROM stock_movements m JOIN warehouses w ON w.id=m.warehouse_id WHERE DATE(m.created_at) BETWEEN ? AND ? GROUP BY w.id,w.code,w.name ORDER BY w.name ASC");
    $st->execute([$from, $to]);
    $byWh = $st->fetchAll();
    if (get_str('export') === '1') {
        export_csv('arus-barang-' . $from . '-' . $to . '.csv', ['Periode Dari', 'Sampai', 'Jenis Mutasi', 'Jumlah Transaksi', 'Total Masuk', 'Total Keluar'], array_map(fn($r) => [$from, $to, $r['type'], $r['cnt'], $r['masuk'], $r['keluar']], $byType));
    }
    $typeLabel = ['opening'=>'Stok Awal','in'=>'Masuk','out'=>'Keluar','transfer_in'=>'Transfer Masuk','transfer_out'=>'Transfer Keluar','adjustment'=>'Penyesuaian','opname'=>'Opname'];
    ?>
    <form class="filters" method="get" action="index.php">
      <input type="hidden" name="page" value="reports"><input type="hidden" name="type" value="flow">
      <div class="field"><label for="dari">Dari</label><input type="date" id="dari" name="dari" value="<?= e($from) ?>"></div>
      <div class="field"><label for="sampai">Sampai</label><input type="date" id="sampai" name="sampai" value="<?= e($to) ?>"></div>
      <button class="btn btn-primary" type="submit">Tampilkan</button>
    </form>
    <div class="grid-2">
      <section class="card"><h3>Menurut Jenis Mutasi</h3><div class="table-wrap mt"><table><thead><tr><th>Jenis</th><th class="num">Transaksi</th><th class="num">Masuk</th><th class="num">Keluar</th></tr></thead><tbody>
      <?php if (!$byType) : ?><tr><td colspan="4"><div class="empty">Tidak ada mutasi pada periode ini.</div></td></tr><?php endif; ?>
      <?php foreach ($byType as $r) : ?><tr><td><strong><?= e($typeLabel[$r['type']] ?? $r['type']) ?></strong></td><td class="num"><?= (int)$r['cnt'] ?></td><td class="num" style="color:var(--primary)"><?= fmt_qty((float)$r['masuk']) ?></td><td class="num" style="color:var(--amber)"><?= fmt_qty((float)$r['keluar']) ?></td></tr><?php endforeach; ?>
      </tbody></table></div></section>
      <section class="card"><h3>Menurut Gudang</h3><div class="table-wrap mt"><table><thead><tr><th>Gudang</th><th class="num">Masuk</th><th class="num">Keluar</th><th class="num">Netto</th></tr></thead><tbody>
      <?php if (!$byWh) : ?><tr><td colspan="4"><div class="empty">Tidak ada mutasi pada periode ini.</div></td></tr><?php endif; ?>
      <?php foreach ($byWh as $r) : $net = (float)$r['masuk'] - (float)$r['keluar']; ?><tr><td><strong><?= e($r['code']) ?></strong> — <?= e($r['name']) ?></td><td class="num" style="color:var(--primary)"><?= fmt_qty((float)$r['masuk']) ?></td><td class="num" style="color:var(--amber)"><?= fmt_qty((float)$r['keluar']) ?></td><td class="num" style="font-weight:700;color:<?= $net >= 0 ? 'var(--primary)' : 'var(--red)' ?>"><?= ($net > 0 ? '+' : '') ?><?= fmt_qty($net) ?></td></tr><?php endforeach; ?>
      </tbody></table></div><p class="small muted mt">Detail per produk tersedia di <a href="index.php?page=movements&dari=<?= e($from) ?>&sampai=<?= e($to) ?>">Kartu Stok &amp; Mutasi</a>.</p></section>
    </div>
    <?php
    return;
}

if ($type === 'expiry') {
    $horizon = (int)($_GET['horizon'] ?? 30);
    if (!in_array($horizon, [7, 30, 90, 365], true)) $horizon = 30;
    $st = $pdo->prepare("SELECT b.*, p.name AS prod_name, p.sku, w.code AS wh_code, u.symbol FROM stock_batches b JOIN products p ON p.id=b.product_id JOIN warehouses w ON w.id=b.warehouse_id LEFT JOIN units u ON u.id=p.unit_id
                        WHERE b.qty>0 AND b.expiry_date IS NOT NULL AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL ? DAY) ORDER BY b.expiry_date ASC");
    $st->execute([$horizon]);
    $rows = $st->fetchAll();
    if (get_str('export') === '1') {
        export_csv('kedaluwarsa-' . date('Ymd') . '.csv', ['Produk', 'SKU', 'Gudang', 'Batch', 'Kedaluwarsa', 'Sisa Qty'], array_map(fn($r) => [$r['prod_name'], $r['sku'], $r['wh_code'], $r['batch_no'], $r['expiry_date'], $r['qty']], $rows));
    }
    ?>
    <form class="filters" method="get" action="index.php">
      <input type="hidden" name="page" value="reports"><input type="hidden" name="type" value="expiry">
      <div class="field"><label for="horizon">Tampilkan yang kedaluwarsa dalam</label>
        <select id="horizon" name="horizon">
          <?php foreach ([7=>'7 hari',30=>'30 hari',90=>'90 hari',365=>'1 tahun'] as $v=>$lab) : ?><option value="<?= $v ?>"<?= $horizon === $v ? ' selected' : '' ?>><?= $lab ?></option><?php endforeach; ?>
        </select></div>
      <button class="btn btn-primary" type="submit">Tampilkan</button>
    </form>
    <section class="card">
      <p class="card-sub">Batch yang sudah lewat tanggal kedaluwarsa ditandai merah — segera keluarkan dari stok (Barang Keluar dengan alasan penghapusan) atau kembalikan ke supplier. Prioritaskan pengiriman FEFO.</p>
      <div class="table-wrap"><table><thead><tr><th>Produk</th><th>Gudang</th><th>Batch</th><th>Kedaluwarsa</th><th class="num">Sisa</th><th class="center">Status</th></tr></thead><tbody>
      <?php if (!$rows) : ?><tr><td colspan="6"><div class="empty">Tidak ada batch yang kedaluwarsa dalam rentang ini. 🎉</div></td></tr><?php endif; ?>
      <?php foreach ($rows as $r) : $days = (int)((strtotime($r['expiry_date']) - strtotime(date('Y-m-d'))) / 86400); ?>
        <tr><td><strong><?= e($r['prod_name']) ?></strong><br><small class="muted"><?= e($r['sku']) ?></small></td><td><?= e($r['wh_code']) ?></td><td><?= e($r['batch_no'] ?: '-') ?></td>
        <td><?= e(fmt_date($r['expiry_date'])) ?></td><td class="num"><?= fmt_qty((float)$r['qty']) ?> <?= e($r['symbol'] ?? '') ?></td>
        <td class="center"><?php if ($days < 0) : ?><span class="badge" style="--badge:#dc2626">Lewat <?= abs($days) ?> hari</span><?php elseif ($days === 0) : ?><span class="badge" style="--badge:#dc2626">Hari ini</span><?php else : ?><span class="badge" style="--badge:#d97706">Sisa <?= $days ?> hari</span><?php endif; ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php
    return;
}

// purchases outstanding
$rows = $pdo->query("SELECT po.*, s.name AS sup_name FROM purchase_orders po JOIN suppliers s ON s.id=po.supplier_id WHERE po.status IN ('ordered','partial') ORDER BY po.expected_date ASC, po.id DESC")->fetchAll();
if (get_str('export') === '1') {
    $out = [];
    foreach ($rows as $r) {
        $st = $pdo->prepare("SELECT p.name, pi.qty, pi.received_qty FROM purchase_items pi JOIN products p ON p.id=pi.product_id WHERE pi.purchase_id=?");
        $st->execute([$r['id']]);
        $detail = [];
        foreach ($st->fetchAll() as $it) $detail[] = $it['name'] . ' (sisa ' . fmt_qty((float)$it['qty'] - (float)$it['received_qty']) . ')';
        $out[] = [$r['code'], $r['sup_name'], $r['order_date'], $r['expected_date'] ?? '', $r['status'], implode('; ', $detail)];
    }
    export_csv('po-outstanding-' . date('Ymd') . '.csv', ['Kode PO', 'Supplier', 'Tanggal PO', 'Estimasi Tiba', 'Status', 'Sisa Item'], $out);
}
?>
<section class="card">
  <p class="card-sub">Purchase Order yang sudah dikirim ke supplier namun belum diterima penuh — beserta sisa item yang masih ditunggu.</p>
  <div class="table-wrap"><table><thead><tr><th>PO</th><th>Supplier</th><th>Estimasi Tiba</th><th>Sisa yang Ditunggu</th><th class="center">Status</th><th>Aksi</th></tr></thead><tbody>
  <?php if (!$rows) : ?><tr><td colspan="6"><div class="empty">Tidak ada PO outstanding. Semua pengiriman supplier sudah diterima penuh.</div></td></tr><?php endif; ?>
  <?php foreach ($rows as $r) : ?>
    <?php $st = $pdo->prepare("SELECT p.name, pi.qty, pi.received_qty FROM purchase_items pi JOIN products p ON p.id=pi.product_id WHERE pi.purchase_id=? AND pi.received_qty < pi.qty"); $st->execute([$r['id']]); $rem = $st->fetchAll(); ?>
    <tr><td><a href="index.php?page=purchases&action=view&id=<?= (int)$r['id'] ?>"><strong><?= e($r['code']) ?></strong></a></td><td><?= e($r['sup_name']) ?></td><td><?= e(fmt_date($r['expected_date'])) ?></td>
    <td class="small"><?php foreach ($rem as $it) echo e($it['name']) . ' — sisa <strong>' . fmt_qty((float)$it['qty'] - (float)$it['received_qty']) . '</strong><br>'; ?></td>
    <td class="center"><?= status_badge($r['status']) ?></td>
    <td><a class="btn btn-sm btn-outline" href="index.php?page=purchases&action=view&id=<?= (int)$r['id'] ?>">Proses Penerimaan</a></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</section>
