<?php
declare(strict_types=1);
require_can(['admin', 'manager', 'operator']);
$pdo = db();
$user = current_user();
$actionGet = get_str('action');

// ===== POST actions =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = post_str('action');

    if ($act === 'create') {
        $supplierId = post_int('supplier_id');
        $orderDate = post_str('order_date') ?: date('Y-m-d');
        $expected = post_str('expected_date') ?: null;
        $note = post_str('note');
        $targetStatus = post_str('submit_status') === 'ordered' ? 'ordered' : 'draft';
        $pids = $_POST['items']['product_id'] ?? [];
        $qtys = $_POST['items']['qty'] ?? [];
        $prices = $_POST['items']['price'] ?? [];
        $valid = [];
        if (is_array($pids)) {
            foreach ($pids as $i => $pid) {
                $pid = (int)$pid; $qty = is_numeric($qtys[$i] ?? '') ? (float)$qtys[$i] : 0; $price = is_numeric($prices[$i] ?? '') ? (float)$prices[$i] : 0;
                if ($pid > 0 && $qty > 0) $valid[] = [$pid, $qty, $price];
            }
        }
        try {
            if ($supplierId <= 0) throw new RuntimeException('Pilih supplier terlebih dahulu.');
            if (!$valid) throw new RuntimeException('Tambahkan minimal satu item dengan jumlah > 0.');
            $st = $pdo->prepare("SELECT COUNT(*) FROM suppliers WHERE id=? AND aktif=1");
            $st->execute([$supplierId]);
            if (!(int)$st->fetchColumn()) throw new RuntimeException('Supplier tidak ditemukan / nonaktif.');
            foreach ($valid as [$pid, $qty, $price]) {
                $st = $pdo->prepare("SELECT buy_price FROM products WHERE id=? AND aktif=1");
                $st->execute([$pid]);
                $bp = $st->fetchColumn();
                if ($bp === false) throw new RuntimeException('Ada produk tidak ditemukan / nonaktif pada daftar item.');
            }
            $pdo->beginTransaction();
            $code = next_code($pdo, 'purchase_orders', 'PO');
            $pdo->prepare("INSERT INTO purchase_orders (code,supplier_id,order_date,expected_date,status,note,created_by) VALUES (?,?,?,?,?,?,?)")
                ->execute([$code, $supplierId, $orderDate, $expected, $targetStatus, $note ?: null, (int)$user['id']]);
            $poId = (int)$pdo->lastInsertId();
            $ins = $pdo->prepare("INSERT INTO purchase_items (purchase_id,product_id,qty,received_qty,unit_price) VALUES (?,?,?,0,?)");
            foreach ($valid as [$pid, $qty, $price]) {
                $st = $pdo->prepare("SELECT buy_price FROM products WHERE id=?");
                $st->execute([$pid]);
                $bp = (float)$st->fetchColumn();
                $ins->execute([$poId, $pid, $qty, $price > 0 ? $price : $bp]);
            }
            $pdo->commit();
            audit('create_purchase', 'purchase_orders', (string)$poId, $code . ' (' . $targetStatus . ')');
            flash('success', 'Purchase Order <strong>' . e($code) . '</strong> dibuat dengan status <strong>' . e($targetStatus === 'ordered' ? 'Dipesan' : 'Draft') . '</strong>. ' . ($targetStatus === 'draft' ? 'Kirim PO dari halaman detail bila sudah final.' : 'Lakukan penerimaan barang saat supplier mengirim barang.'));
            redirect('index.php?page=purchases&action=view&id=' . $poId);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', e($ex->getMessage()));
            back('index.php?page=purchases&action=create');
        }
    }

    $poId = post_int('id');
    if ($poId > 0 && in_array($act, ['send', 'cancel', 'receive'], true)) {
        try {
            $st = $pdo->prepare("SELECT * FROM purchase_orders WHERE id=? FOR UPDATE");
            $pdo->beginTransaction();
            $st->execute([$poId]);
            $po = $st->fetch();
            if (!$po) throw new RuntimeException('PO tidak ditemukan.');
            if ($act === 'send') {
                if ($po['status'] !== 'draft') throw new RuntimeException('Hanya PO Draft yang dapat dikirim.');
                $pdo->prepare("UPDATE purchase_orders SET status='ordered' WHERE id=?")->execute([$poId]);
                audit('send_purchase', 'purchase_orders', (string)$poId, $po['code']);
                $pdo->commit();
                flash('success', 'PO <strong>' . e($po['code']) . '</strong> telah dikirim ke supplier (status: Dipesan).');
            } elseif ($act === 'cancel') {
                if ($po['status'] === 'received') throw new RuntimeException('PO yang sudah diterima penuh tidak dapat dibatalkan.');
                $recv = $pdo->prepare("SELECT COALESCE(SUM(received_qty),0) FROM purchase_items WHERE purchase_id=?");
                $recv->execute([$poId]);
                if ((float)$recv->fetchColumn() > 0) throw new RuntimeException('PO ini sudah memiliki penerimaan sebagian, tidak dapat dibatalkan. Hubungi manajer bila diperlukan.');
                $pdo->prepare("UPDATE purchase_orders SET status='cancelled' WHERE id=?")->execute([$poId]);
                audit('cancel_purchase', 'purchase_orders', (string)$poId, $po['code']);
                $pdo->commit();
                flash('success', 'PO <strong>' . e($po['code']) . '</strong> dibatalkan.');
            } else { // receive
                if (!in_array($po['status'], ['ordered', 'partial'], true)) throw new RuntimeException('PO belum dikirim atau sudah selesai/dibatalkan. Kirim PO (status Dipesan) terlebih dahulu.');
                $wid = post_int('warehouse_id');
                $batch = post_str('batch_no');
                $expiry = post_str('expiry_date') ?: null;
                if ($wid <= 0) throw new RuntimeException('Pilih gudang penerimaan.');
                $recvData = $_POST['receive'] ?? [];
                $itemsSt = $pdo->prepare("SELECT pi.*, p.track_batch, p.track_expiry, p.name AS prod_name FROM purchase_items pi JOIN products p ON p.id=pi.product_id WHERE pi.purchase_id=?");
                $itemsSt->execute([$poId]);
                $items = $itemsSt->fetchAll();
                $any = false;
                foreach ($items as $it) {
                    $rq = is_numeric($recvData[$it['id']] ?? '') ? (float)$recvData[$it['id']] : 0;
                    if ($rq < 0) throw new RuntimeException('Jumlah diterima tidak boleh negatif.');
                    if ($rq <= 0) continue;
                    $remain = (float)$it['qty'] - (float)$it['received_qty'];
                    if ($rq > $remain) throw new RuntimeException('Jumlah diterima untuk ' . $it['prod_name'] . ' melebihi sisa PO (' . fmt_qty($remain) . ').');
                    if (!empty($it['track_batch']) && $batch === '') throw new RuntimeException('Produk ' . $it['prod_name'] . ' wajib batch. Isi Nomor Batch penerimaan.');
                    if (!empty($it['track_expiry']) && $expiry === null) throw new RuntimeException('Produk ' . $it['prod_name'] . ' wajib tanggal kedaluwarsa. Isi Tanggal Kedaluwarsa.');
                    $any = true;
                }
                if (!$any) throw new RuntimeException('Isi jumlah diterima minimal untuk satu item.');
                foreach ($items as $it) {
                    $rq = (float)($recvData[$it['id']] ?? 0);
                    if ($rq <= 0) continue;
                    move_stock($pdo, (int)$it['product_id'], $wid, $rq, 'in', 'purchase_order', $poId, 'Penerimaan ' . $po['code'], (int)$user['id'], $batch, $expiry, (float)$it['unit_price']);
                    $pdo->prepare("UPDATE purchase_items SET received_qty=received_qty+? WHERE id=?")->execute([$rq, $it['id']]);
                }
                $st2 = $pdo->prepare("SELECT COUNT(*) FROM purchase_items WHERE purchase_id=? AND received_qty < qty - 0.0001");
                $st2->execute([$poId]);
                $remainingItems = (int)$st2->fetchColumn();
                $newStatus = $remainingItems === 0 ? 'received' : 'partial';
                $pdo->prepare("UPDATE purchase_orders SET status=?, received_at=" . ($newStatus === 'received' ? 'NOW()' : 'received_at') . " WHERE id=?")->execute([$newStatus, $poId]);
                audit('receive_purchase', 'purchase_orders', (string)$poId, $po['code'] . ' -> ' . $newStatus);
                $pdo->commit();
                flash('success', 'Penerimaan <strong>' . e($po['code']) . '</strong> tercatat &amp; stok bertambah di gudang tujuan. Status PO kini: ' . status_badge($newStatus));
                redirect('index.php?page=purchases&action=view&id=' . $poId);
            }
            redirect('index.php?page=purchases&action=view&id=' . $poId);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', e($ex->getMessage()));
            back('index.php?page=purchases&action=view&id=' . $poId);
        }
    }
    redirect('index.php?page=purchases');
}

// ===== Vue détail / cetak =====
if ($actionGet === 'view') {
    $poId = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare("SELECT po.*, s.name AS sup_name, s.company, s.pic, s.phone, s.email, s.address AS sup_address, s.payment_term, u.username AS creator
                         FROM purchase_orders po JOIN suppliers s ON s.id=po.supplier_id LEFT JOIN users u ON u.id=po.created_by WHERE po.id=?");
    $st->execute([$poId]);
    $po = $st->fetch();
    if (!$po) {
        flash('error', 'PO tidak ditemukan.');
        redirect('index.php?page=purchases');
    }
    $st = $pdo->prepare("SELECT pi.*, p.name AS prod_name, p.sku, u.symbol FROM purchase_items pi JOIN products p ON p.id=pi.product_id LEFT JOIN units u ON u.id=p.unit_id WHERE pi.purchase_id=? ORDER BY pi.id ASC");
    $st->execute([$poId]);
    $items = $st->fetchAll();
    $total = 0;
    foreach ($items as $it) $total += (float)$it['qty'] * (float)$it['unit_price'];
    $warehouses = $pdo->query("SELECT * FROM warehouses WHERE aktif=1 ORDER BY name ASC")->fetchAll();

    if (isset($_GET['print'])) {
        $company = setting('company_name', APP_NAME);
        ?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>PO <?= e($po['code']) ?></title>
<style>body{font-family:Arial,sans-serif;margin:34px;color:#111}h1{margin:0;font-size:22px}.muted{color:#555;font-size:12.5px}table{width:100%;border-collapse:collapse;margin-top:16px;font-size:13px}th,td{border:1px solid #999;padding:8px}th{background:#eee;text-align:left}.num{text-align:right}.head{display:flex;justify-content:space-between;border-bottom:3px solid #0f766e;padding-bottom:14px}.grid2{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:16px;font-size:13px}@media print{.no-print{display:none}}</style></head>
<body>
<div class="head"><div><h1><?= e($company) ?></h1><div class="muted"><?= e(setting('company_address')) ?> · <?= e(setting('company_phone')) ?> · <?= e(setting('company_email')) ?></div></div><div style="text-align:right"><h1 style="color:#0f766e">PURCHASE ORDER</h1><div class="muted"><?= e($po['code']) ?></div></div></div>
<div class="grid2">
<div><strong>Supplier:</strong><br><?= e($po['sup_name']) ?><?= $po['company'] ? '<br>' . e($po['company']) : '' ?><br><?= e($po['sup_address'] ?? '') ?><br>PIC: <?= e($po['pic'] ?? '-') ?> · <?= e($po['phone'] ?? '-') ?><br><?= e($po['email'] ?? '') ?></div>
<div><strong>Tanggal PO:</strong> <?= e(fmt_date($po['order_date'])) ?><br><strong>Estimasi Tiba:</strong> <?= e(fmt_date($po['expected_date'])) ?><br><strong>Status:</strong> <?= e($po['status']) ?><br><strong>Syarat Bayar:</strong> <?= e($po['payment_term'] ?? '-') ?><?= $po['note'] ? '<br><strong>Catatan:</strong> ' . e($po['note']) : '' ?></div>
</div>
<table><thead><tr><th>No</th><th>Produk</th><th class="num">Qty Pesan</th><th class="num">Sudah Diterima</th><th class="num">Harga Satuan</th><th class="num">Subtotal</th></tr></thead>
<tbody><?php $no = 1; foreach ($items as $it) : ?><tr><td><?= $no++ ?></td><td><?= e($it['prod_name']) ?> <span class="muted">(<?= e($it['sku']) ?>)</span></td><td class="num"><?= fmt_qty((float)$it['qty']) ?> <?= e($it['symbol'] ?? '') ?></td><td class="num"><?= fmt_qty((float)$it['received_qty']) ?></td><td class="num"><?= e(rp((float)$it['unit_price'])) ?></td><td class="num"><?= e(rp((float)$it['qty'] * (float)$it['unit_price'])) ?></td></tr><?php endforeach; ?>
<tr><td colspan="5" style="text-align:right;font-weight:bold">TOTAL PO</td><td class="num" style="font-weight:bold"><?= e(rp($total)) ?></td></tr></tbody></table>
<p class="muted" style="margin-top:22px">Dokumen ini dibuat otomatis oleh Inventori Pro pada <?= e(fmt_datetime(date('Y-m-d H:i:s'))) ?>. Mohon konfirmasi penerimaan PO ini kepada bagian pengadaan kami.</p>
<button class="no-print" onclick="window.print()" style="padding:10px 18px;background:#0f766e;color:#fff;border:0;border-radius:8px;cursor:pointer;font-weight:bold">Cetak / Simpan PDF</button>
<button class="no-print" onclick="window.close()" style="padding:10px 18px;border-radius:8px;cursor:pointer">Tutup</button>
</body></html>
        <?php
        exit;
    }

    page_head('Detail Purchase Order — ' . $po['code'], 'Supplier: ' . $po['sup_name'] . ' · Total ' . rp($total),
        '<a class="btn btn-outline" target="_blank" href="index.php?page=purchases&action=view&id=' . $poId . '&print=1">⎙ Cetak PO</a><a class="btn btn-outline" href="index.php?page=purchases">← Semua PO</a>');
    ?>
<div class="grid-2">
<section class="card">
  <div class="flex" style="justify-content:space-between"><h3 style="margin:0">Item PO</h3><?= status_badge($po['status']) ?></div>
  <div class="table-wrap mt"><table>
    <thead><tr><th>Produk</th><th class="num">Pesan</th><th class="num">Diterima</th><th class="num">Sisa</th><th class="num">Harga</th><th class="num">Subtotal</th></tr></thead>
    <tbody>
    <?php foreach ($items as $it) : $remain = (float)$it['qty'] - (float)$it['received_qty']; ?>
      <tr><td><strong><?= e($it['prod_name']) ?></strong><br><small class="muted"><?= e($it['sku']) ?></small></td>
      <td class="num"><?= fmt_qty((float)$it['qty']) ?> <?= e($it['symbol'] ?? '') ?></td>
      <td class="num" style="color:var(--primary);font-weight:700"><?= fmt_qty((float)$it['received_qty']) ?></td>
      <td class="num" style="color:<?= $remain <= 0 ? 'var(--green)' : 'var(--amber)' ?>;font-weight:700"><?= fmt_qty($remain) ?></td>
      <td class="num"><?= e(rp((float)$it['unit_price'])) ?></td>
      <td class="num"><?= e(rp((float)$it['qty'] * (float)$it['unit_price'])) ?></td></tr>
    <?php endforeach; ?>
    <tr><td colspan="5" style="text-align:right;font-weight:800">Total PO</td><td class="num" style="font-weight:800"><?= e(rp($total)) ?></td></tr>
    </tbody></table></div>
  <?php if ($po['status'] === 'draft') : ?>
    <form method="post" class="mt" action="index.php?page=purchases"><?= csrf_field() ?><input type="hidden" name="action" value="send"><input type="hidden" name="id" value="<?= $poId ?>"><button class="btn btn-primary" type="submit">Kirim PO ke Supplier (status: Dipesan)</button></form>
  <?php endif; ?>
  <?php if (in_array($po['status'], ['draft', 'ordered'], true)) : ?>
    <form method="post" class="mt" action="index.php?page=purchases"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= $poId ?>"><button class="btn btn-danger js-confirm" type="submit" data-confirm="Batalkan PO ini? PO yang dibatalkan tidak dapat diubah lagi.">Batalkan PO</button></form>
  <?php endif; ?>
</section>

<section class="card">
  <h3>Informasi PO</h3>
  <dl class="kv mt">
    <dt>Kode PO</dt><dd><strong><?= e($po['code']) ?></strong></dd>
    <dt>Supplier</dt><dd><?= e($po['sup_name']) ?><?= $po['company'] ? ' (' . e($po['company']) . ')' : '' ?><br><small class="muted">PIC <?= e($po['pic'] ?? '-') ?> · <?= e($po['phone'] ?? '-') ?></small></dd>
    <dt>Tanggal PO</dt><dd><?= e(fmt_date($po['order_date'])) ?></dd>
    <dt>Estimasi Tiba</dt><dd><?= e(fmt_date($po['expected_date'])) ?></dd>
    <dt>Syarat Bayar</dt><dd><?= e($po['payment_term'] ?? '-') ?></dd>
    <dt>Dibuat Oleh</dt><dd><?= e($po['creator'] ?? '-') ?> · <?= e(fmt_datetime($po['created_at'])) ?></dd>
    <dt>Catatan</dt><dd><?= e($po['note'] ?? '-') ?></dd>
  </dl>

  <?php if (in_array($po['status'], ['ordered', 'partial'], true)) : ?>
    <hr style="border:0;border-top:1px solid var(--line);margin:20px 0">
    <h3>Penerimaan Barang</h3>
    <p class="card-sub">Isi jumlah yang benar-benar diterima sekarang (boleh sebagian). Stok gudang tujuan bertambah otomatis.</p>
    <form method="post" action="index.php?page=purchases">
      <?= csrf_field() ?><input type="hidden" name="action" value="receive"><input type="hidden" name="id" value="<?= $poId ?>">
      <div class="form-grid" style="grid-template-columns:1fr 1fr">
        <div class="field"><label for="warehouse_id">Gudang Penerimaan <span class="req">*</span></label>
          <select id="warehouse_id" name="warehouse_id" required><option value="">— Pilih gudang —</option>
          <?php foreach ($warehouses as $w) : ?><option value="<?= (int)$w['id'] ?>"><?= e($w['code'] . ' — ' . $w['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="batch_no">Nomor Batch (bila dilacak)</label><input type="text" id="batch_no" name="batch_no" placeholder="Berlaku untuk item batch pada penerimaan ini"></div>
        <div class="field"><label for="expiry_date">Kedaluwarsa (bila dilacak)</label><input type="date" id="expiry_date" name="expiry_date"></div>
      </div>
      <div class="table-wrap mt"><table><thead><tr><th>Produk</th><th class="num">Sisa PO</th><th style="width:170px">Diterima Sekarang</th></tr></thead><tbody>
      <?php foreach ($items as $it) : $remain = (float)$it['qty'] - (float)$it['received_qty']; if ($remain <= 0) continue; ?>
        <tr><td><strong><?= e($it['prod_name']) ?></strong><br><small class="muted"><?= e($it['sku']) ?></small></td>
        <td class="num"><?= fmt_qty($remain) ?> <?= e($it['symbol'] ?? '') ?></td>
        <td><input type="number" name="receive[<?= (int)$it['id'] ?>]" min="0" step="any" max="<?= e($remain) ?>" value="<?= fmt_qty($remain) ?>"></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
      <button class="btn btn-primary mt" type="submit" data-confirm="Simpan penerimaan ini dan tambahkan stok ke gudang tujuan?">✓ Simpan Penerimaan</button>
    </form>
  <?php elseif ($po['status'] === 'received') : ?>
    <div class="alert alert-info mt">✓ PO ini sudah diterima penuh pada <?= e(fmt_datetime($po['received_at'])) ?>. Semua item stoknya sudah bertambah di gudang penerimaan masing-masing.</div>
  <?php elseif ($po['status'] === 'cancelled') : ?>
    <div class="alert alert-error mt">PO ini telah dibatalkan.</div>
  <?php endif; ?>
</section>
</div>
    <?php
    return;
}

// ===== Form buat PO =====
if ($actionGet === 'create') {
    $products = $pdo->query("SELECT p.*, u.symbol FROM products p LEFT JOIN units u ON u.id=p.unit_id WHERE p.aktif=1 ORDER BY p.name ASC")->fetchAll();
    $suppliers = $pdo->query("SELECT * FROM suppliers WHERE aktif=1 ORDER BY name ASC")->fetchAll();
    page_head('Buat Purchase Order Baru', 'Pesan barang ke supplier. PO dapat disimpan sebagai Draft, dikirim, lalu diterima sebagian/penuh — stok otomatis bertambah saat penerimaan.');
    ?>
<section class="card">
  <form method="post" action="index.php?page=purchases">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <div class="form-grid">
      <div class="field"><label for="supplier_id">Supplier <span class="req">*</span></label>
        <select id="supplier_id" name="supplier_id" required><option value="">— Pilih supplier —</option>
        <?php foreach ($suppliers as $s) : ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select>
        <div class="help">Belum ada supplier? <a href="index.php?page=suppliers&action=create">Tambah supplier baru</a></div></div>
      <div class="field"><label for="order_date">Tanggal PO</label><input type="date" id="order_date" name="order_date" value="<?= e(date('Y-m-d')) ?>"></div>
      <div class="field"><label for="expected_date">Estimasi Tiba</label><input type="date" id="expected_date" name="expected_date"></div>
      <div class="field span2"><label for="note">Catatan</label><input type="text" id="note" name="note" placeholder="misal: Pengadaan stok ATK triwulan ini"></div>
    </div>

    <h3 class="mt">Item yang Dipesan</h3>
    <p class="card-sub">Harga satuan otomatis terisi dari harga beli produk dan dapat diubah per PO.</p>
    <div class="items-head"><span>Produk</span><span>Jumlah</span><span>Harga Satuan (Rp)</span><span>Subtotal</span><span></span></div>
    <div class="items-editor mt" id="itemsEditor">
      <?php
      $rowHtml = function ($withIndex = true) use ($products) {
          ob_start();
          ?>
          <div class="item-row">
            <div class="field"><label><span class="row-index">1.</span> Produk <span class="req">*</span></label>
              <select name="items[product_id][]" class="item-product" required>
                <option value="">— Pilih produk —</option>
                <?php foreach ($products as $p) : ?><option value="<?= (int)$p['id'] ?>" data-price="<?= e($p['buy_price']) ?>"><?= e($p['name'] . ' (' . $p['sku'] . ')') ?></option><?php endforeach; ?>
              </select></div>
            <div class="field"><label>Jumlah</label><input type="number" name="items[qty][]" min="0" step="any" required placeholder="0"></div>
            <div class="field"><label>Harga (Rp)</label><input type="number" name="items[price][]" min="0" step="any" placeholder="0"></div>
            <div class="field"><label>Subtotal</label><div class="row-subtotal" style="padding:10px 2px;font-weight:700">Rp 0</div></div>
            <button type="button" class="btn btn-outline item-remove" title="Hapus baris" aria-label="Hapus baris">×</button>
          </div>
          <?php
          return ob_get_clean();
      };
      echo $rowHtml();
      ?>
    </div>
    <template id="itemRowTemplate"><?= $rowHtml(false) ?></template>
    <div class="flex mt" style="justify-content:space-between">
      <button type="button" class="btn btn-outline" id="addItemRow">+ Tambah Item</button>
      <div style="font-size:17px">Total PO: <strong id="grandTotal">Rp 0</strong></div>
    </div>
    <div class="flex mt">
      <button type="submit" name="submit_status" value="draft" class="btn btn-outline">Simpan sebagai Draft</button>
      <button type="submit" name="submit_status" value="ordered" class="btn btn-primary">Buat &amp; Kirim ke Supplier</button>
      <a class="btn btn-outline" href="index.php?page=purchases">Batal</a>
    </div>
  </form>
  <script>
    var ed = document.getElementById('itemsEditor');
    if (ed) ed.addEventListener('change', function (ev) {
      var sel = ev.target.closest('.item-product'); if (!sel) return;
      var row = sel.closest('.item-row'); var priceInput = row.querySelector('[name$="[price]"]');
      var opt = sel.options[sel.selectedIndex];
      if (opt && opt.dataset.price && priceInput) { priceInput.value = opt.dataset.price; priceInput.dispatchEvent(new Event('input', { bubbles: true })); }
    });
  </script>
</section>
    <?php
    return;
}

// ===== Daftar PO =====
$q = get_str('q');
$statusF = get_str('status');
$where = ['1=1']; $params = [];
if ($q !== '') { $where[] = '(po.code LIKE ? OR s.name LIKE ?)'; $params = ['%' . $q . '%', '%' . $q . '%']; }
if ($statusF !== '' && in_array($statusF, ['draft','ordered','partial','received','cancelled'], true)) { $where[] = 'po.status=?'; $params[] = $statusF; }
$whereSql = implode(' AND ', $where);
$st = $pdo->prepare("SELECT COUNT(*) FROM purchase_orders po JOIN suppliers s ON s.id=po.supplier_id WHERE $whereSql");
$st->execute($params);
$totalPo = (int)$st->fetchColumn();
$pg = paginate($totalPo, 15);
$st = $pdo->prepare("SELECT po.*, s.name AS sup_name, (SELECT COALESCE(SUM(pi.qty*pi.unit_price),0) FROM purchase_items pi WHERE pi.purchase_id=po.id) AS po_total
                     FROM purchase_orders po JOIN suppliers s ON s.id=po.supplier_id WHERE $whereSql ORDER BY po.id DESC LIMIT ? OFFSET ?");
$st->execute([...$params, $pg['per'], $pg['offset']]);
$pos = $st->fetchAll();

page_head('Purchase Order (Pembelian)', 'Kelola pemesanan ke supplier: draft → dikirim → diterima sebagian/penuh. Penerimaan otomatis menambah stok gudang tujuan.',
    '<a class="btn btn-primary" href="index.php?page=purchases&action=create">+ PO Baru</a>');
?>
<form class="filters" method="get" action="index.php">
  <input type="hidden" name="page" value="purchases">
  <div class="field grow"><label for="q">Cari kode PO / supplier</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="misal: PO/2026…"></div>
  <div class="field"><label for="status">Status</label>
    <select id="status" name="status">
      <option value="">Semua status</option>
      <?php foreach (['draft'=>'Draft','ordered'=>'Dipesan','partial'=>'Sebagian Diterima','received'=>'Diterima Selesai','cancelled'=>'Dibatalkan'] as $v=>$lab) : ?><option value="<?= e($v) ?>"<?= $statusF === $v ? ' selected' : '' ?>><?= e($lab) ?></option><?php endforeach; ?>
    </select></div>
  <button class="btn btn-primary" type="submit">Tampilkan</button>
  <?php if ($q || $statusF) : ?><a class="btn btn-outline" href="index.php?page=purchases">Reset</a><?php endif; ?>
</form>

<section class="card">
  <div class="flex" style="justify-content:space-between"><h3 style="margin:0">Daftar Purchase Order</h3><span class="muted small"><?= number_format($totalPo, 0, ',', '.') ?> PO</span></div>
  <div class="table-wrap mt"><table>
    <thead><tr><th>Kode PO</th><th>Supplier</th><th>Tanggal</th><th>Estimasi Tiba</th><th class="num">Total Nilai</th><th class="center">Status</th><th class="num">Aksi</th></tr></thead>
    <tbody>
    <?php if (!$pos) : ?><tr><td colspan="7"><div class="empty"><?= icon('truck') ?><p>Belum ada Purchase Order.<br><a href="index.php?page=purchases&action=create">Buat PO pertama →</a></p></div></td></tr><?php endif; ?>
    <?php foreach ($pos as $po) : ?>
      <tr><td><a href="index.php?page=purchases&action=view&id=<?= (int)$po['id'] ?>"><strong><?= e($po['code']) ?></strong></a></td>
      <td><?= e($po['sup_name']) ?></td><td><?= e(fmt_date($po['order_date'])) ?></td><td><?= e(fmt_date($po['expected_date'])) ?></td>
      <td class="num"><?= e(rp((float)$po['po_total'])) ?></td><td class="center"><?= status_badge($po['status']) ?></td>
      <td><div class="row-actions"><a class="btn btn-sm btn-outline" href="index.php?page=purchases&action=view&id=<?= (int)$po['id'] ?>">Detail / Terima</a><a class="btn btn-sm btn-outline" target="_blank" href="index.php?page=purchases&action=view&id=<?= (int)$po['id'] ?>&print=1">Cetak</a></div></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= pagination_links($pg, array_filter(['page' => 'purchases', 'q' => $q, 'status' => $statusF])) ?>
</section>
