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
    $expiry = post_str('expiry_date') ?: null;
    $note = post_str('note');
    $supplierId = post_int('supplier_id') ?: null;
    $date = post_str('txn_date') ?: date('Y-m-d');
    try {
        if ($pid <= 0 || $wid <= 0 || $qty <= 0) throw new RuntimeException('Produk, gudang, dan jumlah (> 0) wajib diisi dengan benar.');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) throw new RuntimeException('Format tanggal tidak valid.');

        $st = $pdo->prepare("SELECT * FROM products WHERE id=? AND aktif=1");
        $st->execute([$pid]);
        $prod = $st->fetch();
        if (!$prod) throw new RuntimeException('Produk tidak ditemukan atau sudah nonaktif.');
        if (!empty($prod['track_batch']) && $batch === '') throw new RuntimeException('Produk ini wajib dilacak batch-nya. Isi Nomor Batch.');
        if (!empty($prod['track_expiry']) && $expiry === null) throw new RuntimeException('Produk ini wajib dilacak kedaluwarsanya. Isi Tanggal Kedaluwarsa.');
        $price = post_float('unit_price', (float)$prod['buy_price']);
        if ($price < 0) throw new RuntimeException('Harga tidak valid.');

        $pdo->beginTransaction();
        move_stock($pdo, $pid, $wid, $qty, 'in', 'goods_receipt', $supplierId, ($note !== '' ? $note : null), (int)$user['id'], $batch, $expiry, $price);
        $mid = (int)$pdo->lastInsertId();
        $pdo->prepare("UPDATE stock_movements SET created_at=? WHERE id=?")->execute([$date . ' ' . date('H:i:s'), $mid]);
        $pdo->commit();
        audit('stock_in', 'products', (string)$pid, "Masuk $qty ke gudang $wid" . ($supplierId ? " supplier#$supplierId" : '') . ($batch ? " batch $batch" : ''));
        $newQty = stock_qty($pdo, $pid, $wid);
        flash('success', 'Barang masuk tercatat: <strong>' . e($prod['name']) . '</strong> +' . fmt_qty($qty) . '. Stok kini <strong>' . fmt_qty($newQty) . '</strong> di gudang tujuan.');
        redirect('index.php?page=stock_in');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('error', e($ex->getMessage()));
        back('index.php?page=stock_in');
    }
}

$products = $pdo->query("SELECT p.*, u.symbol FROM products p LEFT JOIN units u ON u.id=p.unit_id WHERE p.aktif=1 ORDER BY p.name ASC")->fetchAll();
$warehouses = $pdo->query("SELECT * FROM warehouses WHERE aktif=1 ORDER BY name ASC")->fetchAll();
$suppliers = $pdo->query("SELECT * FROM suppliers WHERE aktif=1 ORDER BY name ASC")->fetchAll();
$recent = $pdo->query("SELECT m.*, p.name AS prod_name, w.code AS wh_code, u.username FROM stock_movements m JOIN products p ON p.id=m.product_id JOIN warehouses w ON w.id=m.warehouse_id LEFT JOIN users u ON u.id=m.user_id WHERE m.type='in' ORDER BY m.id DESC LIMIT 15")->fetchAll();

page_head('Barang Masuk', 'Catat penerimaan barang ke gudang — untuk pembelian supplier, stok awal, atau pengembalian. Stok dan kartu stok diperbarui otomatis.');
?>
<section class="card">
  <h3>Form Penerimaan Barang</h3>
  <p class="card-sub">Pilih produk &amp; gudang terlebih dahulu untuk melihat stok saat ini. Isi batch/kedaluwarsa bila produk mewajibkannya.</p>
  <form method="post" action="index.php?page=stock_in">
    <?= csrf_field() ?>
    <div class="form-grid">
      <div class="field"><label for="warehouseSelect">Gudang Tujuan <span class="req">*</span></label>
        <select id="warehouseSelect" name="warehouse_id" required>
          <option value="">— Pilih gudang —</option>
          <?php foreach ($warehouses as $w) : ?><option value="<?= (int)$w['id'] ?>"><?= e($w['code'] . ' — ' . $w['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field span2"><label for="productSelect">Produk <span class="req">*</span></label>
        <select id="productSelect" name="product_id" required>
          <option value="">— Pilih produk —</option>
          <?php foreach ($products as $p) : ?><option value="<?= (int)$p['id'] ?>" data-price="<?= e($p['buy_price']) ?>"><?= e($p['name'] . ' (' . $p['sku'] . ')') ?><?= !empty($p['track_batch']) ? ' · batch' : '' ?><?= !empty($p['track_expiry']) ? ' · kedaluwarsa' : '' ?></option><?php endforeach; ?>
        </select>
        <div class="help" id="stockInfo">Stok saat ini akan ditampilkan setelah produk &amp; gudang dipilih.</div></div>
      <div class="field"><label for="qty">Jumlah Masuk <span class="req">*</span></label><input type="number" id="qty" name="qty" min="0" step="any" required placeholder="0"></div>
      <div class="field"><label for="unit_price">Harga Beli per Unit (Rp)</label><input type="number" id="unit_price" name="unit_price" min="0" step="any" placeholder="Otomatis dari harga produk"><div class="help">Kosongkan untuk memakai harga beli produk.</div></div>
      <div class="field"><label for="supplier_id">Supplier (bila pembelian)</label>
        <select id="supplier_id" name="supplier_id"><option value="">— Manual / bukan pembelian —</option>
        <?php foreach ($suppliers as $s) : ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?>
        </select><div class="help">Untuk PO resmi gunakan menu Purchase Order agar kuantitas PO ikut ter-update.</div></div>
      <div class="field"><label for="batch_no">Nomor Batch</label><input type="text" id="batch_no" name="batch_no" placeholder="misal: BATCH-2026-001"></div>
      <div class="field"><label for="expiry_date">Tanggal Kedaluwarsa</label><input type="date" id="expiry_date" name="expiry_date"></div>
      <div class="field"><label for="txn_date">Tanggal Penerimaan</label><input type="date" id="txn_date" name="txn_date" value="<?= e(date('Y-m-d')) ?>"></div>
      <div class="field span2"><label for="note">Keterangan</label><input type="text" id="note" name="note" placeholder="misal: Surat jalan SJ-123, terima dari supplier…"></div>
    </div>
    <div class="flex mt">
      <button type="submit" class="btn btn-primary">✓ Simpan Barang Masuk</button>
      <a class="btn btn-outline" href="index.php?page=purchases">Buat PO untuk Supplier</a>
    </div>
  </form>
  <script>
    var ps = document.getElementById('productSelect'), up = document.getElementById('unit_price');
    if (ps && up) ps.addEventListener('change', function () { var o = ps.options[ps.selectedIndex]; if (o && o.dataset.price) up.value = o.dataset.price; });
  </script>
</section>

<section class="card">
  <h3>Penerimaan Terakhir</h3>
  <div class="table-wrap mt">
    <table><thead><tr><th>Waktu</th><th>Produk</th><th>Gudang</th><th>Batch / Exp.</th><th class="num">Jumlah</th><th>Oleh</th><th>Keterangan</th></tr></thead>
    <tbody>
    <?php if (!$recent) : ?><tr><td colspan="7"><div class="empty">Belum ada barang masuk yang tercatat.</div></td></tr><?php endif; ?>
    <?php foreach ($recent as $m) : ?>
      <tr><td class="small muted"><?= e(fmt_datetime($m['created_at'])) ?></td><td><strong><?= e($m['prod_name']) ?></strong></td><td><?= e($m['wh_code']) ?></td>
      <td class="small"><?= e($m['batch_no'] ?: '-') ?><?= $m['expiry_date'] ? '<br><span class="muted">Exp ' . e(fmt_date($m['expiry_date'])) . '</span>' : '' ?></td>
      <td class="num" style="color:var(--primary);font-weight:700">+<?= fmt_qty((float)$m['qty_change']) ?></td><td><?= e($m['username'] ?? '-') ?></td><td class="small"><?= e($m['note'] ?? '-') ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
  </div>
  <p class="mt"><a href="index.php?page=movements&type=in">Lihat semua mutasi masuk →</a></p>
</section>
