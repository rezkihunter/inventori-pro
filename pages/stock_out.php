<?php
declare(strict_types=1);
require_can(['admin', 'manager', 'operator']);
$pdo = db();
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $pid = post_int('product_id');
    $wid = post_int('warehouse_id');
    $qty = post_float('qty');
    $batch = post_str('batch_no');
    $destId = post_int('customer_id') ?: null;
    $reason = post_str('reason', 'Pemakaian internal');
    $note = post_str('note');
    $date = post_str('txn_date') ?: date('Y-m-d');
    $fullNote = $reason . ($note !== '' ? ' — ' . $note : '');
    if ($destId) {
        $st = $pdo->prepare("SELECT name FROM customers WHERE id=?");
        $st->execute([$destId]);
        $dn = $st->fetchColumn();
        if ($dn) $fullNote .= ' | Tujuan: ' . $dn;
    }
    try {
        if ($pid <= 0 || $wid <= 0 || $qty <= 0) throw new RuntimeException('Produk, gudang asal, dan jumlah (> 0) wajib diisi dengan benar.');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) throw new RuntimeException('Format tanggal tidak valid.');
        $st = $pdo->prepare("SELECT * FROM products WHERE id=? AND aktif=1");
        $st->execute([$pid]);
        $prod = $st->fetch();
        if (!$prod) throw new RuntimeException('Produk tidak ditemukan atau sudah nonaktif.');
        $avail = stock_qty($pdo, $pid, $wid);
        if ($qty > $avail) throw new RuntimeException('Jumlah keluar (' . fmt_qty($qty) . ') melebihi stok di gudang ini (' . fmt_qty($avail) . '). Transaksi dibatalkan agar stok tidak negatif.');

        $pdo->beginTransaction();
        move_stock($pdo, $pid, $wid, -$qty, 'out', 'goods_issue', $destId, $fullNote, (int)$user['id'], $batch, null, 0);
        $mid = (int)$pdo->lastInsertId();
        $pdo->prepare("UPDATE stock_movements SET created_at=? WHERE id=?")->execute([$date . ' ' . date('H:i:s'), $mid]);
        $pdo->commit();
        audit('stock_out', 'products', (string)$pid, "Keluar $qty dari gudang $wid — $fullNote");
        flash('success', 'Barang keluar tercatat: <strong>' . e($prod['name']) . '</strong> −' . fmt_qty($qty) . '. Sisa stok di gudang ini <strong>' . fmt_qty(stock_qty($pdo, $pid, $wid)) . '</strong>.');
        redirect('index.php?page=stock_out');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('error', e($ex->getMessage()));
        back('index.php?page=stock_out');
    }
}

$products = $pdo->query("SELECT p.*, u.symbol FROM products p LEFT JOIN units u ON u.id=p.unit_id WHERE p.aktif=1 ORDER BY p.name ASC")->fetchAll();
$warehouses = $pdo->query("SELECT * FROM warehouses WHERE aktif=1 ORDER BY name ASC")->fetchAll();
$customers = $pdo->query("SELECT * FROM customers WHERE aktif=1 ORDER BY name ASC")->fetchAll();
$recent = $pdo->query("SELECT m.*, p.name AS prod_name, w.code AS wh_code, u.username FROM stock_movements m JOIN products p ON p.id=m.product_id JOIN warehouses w ON w.id=m.warehouse_id LEFT JOIN users u ON u.id=m.user_id WHERE m.type='out' ORDER BY m.id DESC LIMIT 15")->fetchAll();

page_head('Barang Keluar', 'Catat pengeluaran barang untuk penjualan, pemakaian internal, produksi, atau penghapusan karena rusak/kedaluwarsa. Stok tidak akan pernah minus.');
?>
<section class="card">
  <h3>Form Pengeluaran Barang</h3>
  <p class="card-sub">Sistem menolak transaksi bila jumlah melebihi stok di gudang asal. Pengurangan batch mengikuti FEFO (kedaluwarsa terdekat keluar lebih dulu), kecuali Anda mengisi nomor batch tertentu.</p>
  <form method="post" action="index.php?page=stock_out">
    <?= csrf_field() ?>
    <div class="form-grid">
      <div class="field"><label for="warehouseSelect">Gudang Asal <span class="req">*</span></label>
        <select id="warehouseSelect" name="warehouse_id" required>
          <option value="">— Pilih gudang —</option>
          <?php foreach ($warehouses as $w) : ?><option value="<?= (int)$w['id'] ?>"><?= e($w['code'] . ' — ' . $w['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field span2"><label for="productSelect">Produk <span class="req">*</span></label>
        <select id="productSelect" name="product_id" required>
          <option value="">— Pilih produk —</option>
          <?php foreach ($products as $p) : ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name'] . ' (' . $p['sku'] . ')') ?></option><?php endforeach; ?>
        </select>
        <div class="help" id="stockInfo">Stok tersedia di gudang asal akan ditampilkan di sini.</div></div>
      <div class="field"><label for="qty">Jumlah Keluar <span class="req">*</span></label><input type="number" id="qty" name="qty" min="0" step="any" required placeholder="0"></div>
      <div class="field"><label for="reason">Alasan / Keperluan <span class="req">*</span></label>
        <select id="reason" name="reason" required>
          <?php foreach (['Penjualan ke pelanggan', 'Pemakaian internal', 'Pemakaian produksi', 'Serah ke departemen lain', 'Rusak / kedaluwarsa (penghapusan)', 'Lainnya'] as $r) : ?><option><?= e($r) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label for="customer_id">Tujuan (Pelanggan / Departemen)</label>
        <select id="customer_id" name="customer_id"><option value="">— Tidak dipilih —</option>
        <?php foreach ($customers as $c) : ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name'] . ' (' . $c['type'] . ')') ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label for="batch_no">Nomor Batch (opsional)</label><input type="text" id="batch_no" name="batch_no" placeholder="Kosongkan = FEFO otomatis"></div>
      <div class="field"><label for="txn_date">Tanggal Pengeluaran</label><input type="date" id="txn_date" name="txn_date" value="<?= e(date('Y-m-d')) ?>"></div>
      <div class="field span2"><label for="note">Keterangan</label><input type="text" id="note" name="note" placeholder="misal: DO-2026-045, kebutuhan proyek…"></div>
    </div>
    <div class="flex mt"><button type="submit" class="btn btn-primary">✓ Simpan Barang Keluar</button></div>
  </form>
</section>

<section class="card">
  <h3>Pengeluaran Terakhir</h3>
  <div class="table-wrap mt">
    <table><thead><tr><th>Waktu</th><th>Produk</th><th>Gudang</th><th>Batch</th><th class="num">Jumlah</th><th>Oleh</th><th>Keterangan</th></tr></thead>
    <tbody>
    <?php if (!$recent) : ?><tr><td colspan="7"><div class="empty">Belum ada barang keluar yang tercatat.</div></td></tr><?php endif; ?>
    <?php foreach ($recent as $m) : ?>
      <tr><td class="small muted"><?= e(fmt_datetime($m['created_at'])) ?></td><td><strong><?= e($m['prod_name']) ?></strong></td><td><?= e($m['wh_code']) ?></td>
      <td class="small"><?= e($m['batch_no'] ?: '-') ?></td>
      <td class="num" style="color:var(--amber);font-weight:700"><?= fmt_qty((float)$m['qty_change']) ?></td><td><?= e($m['username'] ?? '-') ?></td><td class="small"><?= e($m['note'] ?? '-') ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
  </div>
  <p class="mt"><a href="index.php?page=movements&type=out">Lihat semua mutasi keluar →</a></p>
</section>
