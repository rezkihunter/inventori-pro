<?php
declare(strict_types=1);
require_can(['admin', 'manager', 'operator']);
$pdo = db();
$user = current_user();
$actionGet = get_str('action');

// ===== POST =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = post_str('action');

    if ($act === 'create') {
        $from = post_int('from_warehouse_id');
        $to = post_int('to_warehouse_id');
        $note = post_str('note');
        $pids = $_POST['items']['product_id'] ?? [];
        $qtys = $_POST['items']['qty'] ?? [];
        $batches = $_POST['items']['batch_no'] ?? [];
        $expiries = $_POST['items']['expiry_date'] ?? [];
        $valid = [];
        if (is_array($pids)) {
            foreach ($pids as $i => $pid) {
                $pid = (int)$pid; $qty = is_numeric($qtys[$i] ?? '') ? (float)$qtys[$i] : 0;
                if ($pid > 0 && $qty > 0) $valid[] = [$pid, $qty, trim((string)($batches[$i] ?? '')), trim((string)($expiries[$i] ?? '')) ?: null];
            }
        }
        try {
            if ($from <= 0 || $to <= 0) throw new RuntimeException('Pilih gudang asal dan gudang tujuan.');
            if ($from === $to) throw new RuntimeException('Gudang asal dan tujuan harus berbeda.');
            if (!$valid) throw new RuntimeException('Tambahkan minimal satu item dengan jumlah > 0.');
            $pdo->beginTransaction();
            $code = next_code($pdo, 'transfers', 'TRF');
            $pdo->prepare("INSERT INTO transfers (code,from_warehouse_id,to_warehouse_id,status,note,created_by) VALUES (?,?,?,?,?,?)")
                ->execute([$code, $from, $to, 'draft', $note ?: null, (int)$user['id']]);
            $tid = (int)$pdo->lastInsertId();
            $ins = $pdo->prepare("INSERT INTO transfer_items (transfer_id,product_id,qty,batch_no,expiry_date) VALUES (?,?,?,?,?)");
            foreach ($valid as [$pid, $qty, $batch, $expiry]) $ins->execute([$tid, $pid, $qty, $batch ?: null, $expiry]);
            $pdo->commit();
            audit('create_transfer', 'transfers', (string)$tid, $code . ' draft');
            flash('success', 'Transfer <strong>' . e($code) . '</strong> dibuat sebagai Draft. Periksa stok gudang asal, lalu klik <strong>Kirim</strong> dari halaman detail untuk mengurangi stok asal.');
            redirect('index.php?page=transfers&action=view&id=' . $tid);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', e($ex->getMessage()));
            back('index.php?page=transfers&action=create');
        }
    }

    $tid = post_int('id');
    if ($tid > 0 && in_array($act, ['send', 'receive', 'cancel'], true)) {
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT * FROM transfers WHERE id=? FOR UPDATE");
            $st->execute([$tid]);
            $tr = $st->fetch();
            if (!$tr) throw new RuntimeException('Dokumen transfer tidak ditemukan.');
            $st = $pdo->prepare("SELECT ti.*, p.name AS prod_name FROM transfer_items ti JOIN products p ON p.id=ti.product_id WHERE ti.transfer_id=?");
            $st->execute([$tid]);
            $items = $st->fetchAll();

            if ($act === 'send') {
                if ($tr['status'] !== 'draft') throw new RuntimeException('Hanya transfer Draft yang dapat dikirim.');
                foreach ($items as $it) {
                    move_stock($pdo, (int)$it['product_id'], (int)$tr['from_warehouse_id'], -(float)$it['qty'], 'transfer_out', 'transfer', $tid, 'Kirim ' . $tr['code'], (int)$user['id'], $it['batch_no'] ?? '', $it['expiry_date']);
                }
                $pdo->prepare("UPDATE transfers SET status='sent', sent_by=?, sent_at=NOW() WHERE id=?")->execute([(int)$user['id'], $tid]);
                audit('send_transfer', 'transfers', (string)$tid, $tr['code']);
                $pdo->commit();
                flash('success', 'Transfer <strong>' . e($tr['code']) . '</strong> telah dikirim. Stok gudang asal berkurang; barang dalam perjalanan sampai diterima di gudang tujuan.');
            } elseif ($act === 'receive') {
                if ($tr['status'] !== 'sent') throw new RuntimeException('Hanya transfer berstatus Dikirim yang dapat diterima.');
                foreach ($items as $it) {
                    $st2 = $pdo->prepare("SELECT buy_price FROM products WHERE id=?");
                    $st2->execute([$it['product_id']]);
                    move_stock($pdo, (int)$it['product_id'], (int)$tr['to_warehouse_id'], (float)$it['qty'], 'transfer_in', 'transfer', $tid, 'Terima ' . $tr['code'], (int)$user['id'], $it['batch_no'] ?? '', $it['expiry_date'], (float)$st2->fetchColumn());
                }
                $pdo->prepare("UPDATE transfers SET status='received', received_by=?, received_at=NOW() WHERE id=?")->execute([(int)$user['id'], $tid]);
                audit('receive_transfer', 'transfers', (string)$tid, $tr['code']);
                $pdo->commit();
                flash('success', 'Transfer <strong>' . e($tr['code']) . '</strong> diterima. Stok gudang tujuan kini bertambah.');
            } else { // cancel
                if ($tr['status'] !== 'draft') throw new RuntimeException('Hanya transfer Draft yang dapat dibatalkan. Transfer yang sudah dikirim harus diterima di tujuan.');
                $pdo->prepare("UPDATE transfers SET status='cancelled' WHERE id=?")->execute([$tid]);
                audit('cancel_transfer', 'transfers', (string)$tid, $tr['code']);
                $pdo->commit();
                flash('success', 'Transfer <strong>' . e($tr['code']) . '</strong> dibatalkan (tidak ada perubahan stok).');
            }
            redirect('index.php?page=transfers&action=view&id=' . $tid);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', e($ex->getMessage()));
            back('index.php?page=transfers&action=view&id=' . $tid);
        }
    }
    redirect('index.php?page=transfers');
}

// ===== Detail =====
if ($actionGet === 'view') {
    $tid = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare("SELECT t.*, wf.code AS from_code, wf.name AS from_name, wt.code AS to_code, wt.name AS to_name
                         FROM transfers t JOIN warehouses wf ON wf.id=t.from_warehouse_id JOIN warehouses wt ON wt.id=t.to_warehouse_id WHERE t.id=?");
    $st->execute([$tid]);
    $tr = $st->fetch();
    if (!$tr) { flash('error', 'Transfer tidak ditemukan.'); redirect('index.php?page=transfers'); }
    $st = $pdo->prepare("SELECT ti.*, p.name AS prod_name, p.sku, u.symbol FROM transfer_items ti JOIN products p ON p.id=ti.product_id LEFT JOIN units u ON u.id=p.unit_id WHERE ti.transfer_id=?");
    $st->execute([$tid]);
    $items = $st->fetchAll();

    page_head('Detail Transfer — ' . $tr['code'], $tr['from_code'] . ' (' . $tr['from_name'] . ') → ' . $tr['to_code'] . ' (' . $tr['to_name'] . ')',
        '<a class="btn btn-outline" href="index.php?page=transfers">← Semua Transfer</a>');
    ?>
<div class="grid-2">
<section class="card">
  <div class="flex" style="justify-content:space-between"><h3 style="margin:0">Item yang Ditransfer</h3><?= status_badge($tr['status']) ?></div>
  <div class="table-wrap mt"><table>
    <thead><tr><th>Produk</th><th>Batch / Kedaluwarsa</th><th class="num">Jumlah</th></tr></thead>
    <tbody>
    <?php foreach ($items as $it) : ?>
      <tr><td><strong><?= e($it['prod_name']) ?></strong><br><small class="muted"><?= e($it['sku']) ?></small></td>
      <td class="small"><?= e($it['batch_no'] ?? '-') ?><?= $it['expiry_date'] ? '<br><span class="muted">Exp ' . e(fmt_date($it['expiry_date'])) . '</span>' : '' ?></td>
      <td class="num"><strong><?= fmt_qty((float)$it['qty']) ?></strong> <?= e($it['symbol'] ?? '') ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>

  <?php if ($tr['status'] === 'draft') : ?>
    <div class="alert alert-warn mt">Status Draft: stok belum berpindah. Klik Kirim untuk mengurangi stok gudang asal (sistem akan menolak bila stok kurang).</div>
    <div class="flex">
      <form method="post" action="index.php?page=transfers"><?= csrf_field() ?><input type="hidden" name="action" value="send"><input type="hidden" name="id" value="<?= $tid ?>"><button class="btn btn-primary" type="submit">Kirim Barang (kurangi stok asal)</button></form>
      <form method="post" action="index.php?page=transfers"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= $tid ?>"><button class="btn btn-danger js-confirm" type="submit" data-confirm="Batalkan transfer draft ini?">Batalkan</button></form>
    </div>
  <?php elseif ($tr['status'] === 'sent') : ?>
    <div class="alert alert-info mt">Barang dalam perjalanan (stok asal sudah berkurang, tujuan belum bertambah). Klik tombol di bawah setelah barang fisik tiba &amp; diperiksa di gudang tujuan.</div>
    <form method="post" action="index.php?page=transfers"><?= csrf_field() ?><input type="hidden" name="action" value="receive"><input type="hidden" name="id" value="<?= $tid ?>"><button class="btn btn-primary" type="submit" data-confirm="Konfirmasi barang sudah diterima di gudang tujuan?">✓ Barang Diterima di Tujuan (tambah stok tujuan)</button></form>
  <?php elseif ($tr['status'] === 'received') : ?>
    <div class="alert alert-info mt">✓ Transfer selesai &amp; tercatat pada kartu stok kedua gudang pada <?= e(fmt_datetime($tr['received_at'])) ?>.</div>
  <?php else : ?>
    <div class="alert alert-error mt">Transfer ini telah dibatalkan.</div>
  <?php endif; ?>
</section>
<aside class="card">
  <h3>Informasi Transfer</h3>
  <dl class="kv mt">
    <dt>Kode</dt><dd><strong><?= e($tr['code']) ?></strong></dd>
    <dt>Dari</dt><dd><?= e($tr['from_code'] . ' — ' . $tr['from_name']) ?></dd>
    <dt>Ke</dt><dd><?= e($tr['to_code'] . ' — ' . $tr['to_name']) ?></dd>
    <dt>Status</dt><dd><?= status_badge($tr['status']) ?></dd>
    <dt>Catatan</dt><dd><?= e($tr['note'] ?? '-') ?></dd>
    <dt>Dibuat</dt><dd><?= e(fmt_datetime($tr['created_at'])) ?></dd>
    <dt>Dikirim</dt><dd><?= e(fmt_datetime($tr['sent_at'])) ?></dd>
    <dt>Diterima</dt><dd><?= e(fmt_datetime($tr['received_at'])) ?></dd>
  </dl>
  <p class="small muted mt">Alur yang benar: <strong>Draft → Kirim</strong> (stok asal −) → <strong>Diterima</strong> (stok tujuan +). Setiap langkah tercatat di kartu stok masing-masing gudang.</p>
</aside>
</div>
    <?php
    return;
}

// ===== Form buat =====
if ($actionGet === 'create') {
    $products = $pdo->query("SELECT p.*, u.symbol FROM products p LEFT JOIN units u ON u.id=p.unit_id WHERE p.aktif=1 ORDER BY p.name ASC")->fetchAll();
    $warehouses = $pdo->query("SELECT * FROM warehouses WHERE aktif=1 ORDER BY name ASC")->fetchAll();
    page_head('Transfer Antar Gudang — Baru', 'Pindahkan stok dari satu gudang ke gudang lain. Dibuat sebagai Draft, dikirim, lalu dikonfirmasi diterima di tujuan.');
    $rowHtml = function () use ($products) {
        ob_start();
        ?>
        <div class="item-row" style="grid-template-columns:2fr 1fr 1fr 1fr auto">
          <div class="field"><label><span class="row-index">1.</span> Produk <span class="req">*</span></label>
            <select name="items[product_id][]" required><option value="">— Pilih produk —</option>
            <?php foreach ($products as $p) : ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name'] . ' (' . $p['sku'] . ')') ?></option><?php endforeach; ?></select></div>
          <div class="field"><label>Jumlah</label><input type="number" name="items[qty][]" min="0" step="any" required placeholder="0"></div>
          <div class="field"><label>Batch (opsional)</label><input type="text" name="items[batch_no][]" placeholder="—"></div>
          <div class="field"><label>Kedaluwarsa</label><input type="date" name="items[expiry_date][]"></div>
          <button type="button" class="btn btn-outline item-remove" title="Hapus baris" aria-label="Hapus baris">×</button>
        </div>
        <?php
        return ob_get_clean();
    };
    ?>
<section class="card">
  <form method="post" action="index.php?page=transfers">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <div class="form-grid">
      <div class="field"><label for="from_warehouse_id">Gudang Asal <span class="req">*</span></label>
        <select id="from_warehouse_id" name="from_warehouse_id" required><option value="">— Pilih asal —</option>
        <?php foreach ($warehouses as $w) : ?><option value="<?= (int)$w['id'] ?>"><?= e($w['code'] . ' — ' . $w['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="to_warehouse_id">Gudang Tujuan <span class="req">*</span></label>
        <select id="to_warehouse_id" name="to_warehouse_id" required><option value="">— Pilih tujuan —</option>
        <?php foreach ($warehouses as $w) : ?><option value="<?= (int)$w['id'] ?>"><?= e($w['code'] . ' — ' . $w['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field span2"><label for="note">Catatan</label><input type="text" id="note" name="note" placeholder="misal: Penyeimbangan stok cabang Surabaya"></div>
    </div>
    <h3 class="mt">Item yang Dipindahkan</h3>
    <div class="items-editor mt" id="itemsEditor"><?= $rowHtml() ?></div>
    <template id="itemRowTemplate"><?= $rowHtml() ?></template>
    <div class="flex mt"><button type="button" class="btn btn-outline" id="addItemRow">+ Tambah Item</button></div>
    <div class="flex mt">
      <button type="submit" class="btn btn-primary">✓ Simpan sebagai Draft</button>
      <a class="btn btn-outline" href="index.php?page=transfers">Batal</a>
    </div>
  </form>
</section>
    <?php
    return;
}

// ===== Daftar =====
$statusF = get_str('status');
$where = ['1=1']; $params = [];
if ($statusF !== '' && in_array($statusF, ['draft','sent','received','cancelled'], true)) { $where[] = 't.status=?'; $params[] = $statusF; }
$whereSql = implode(' AND ', $where);
$st = $pdo->prepare("SELECT COUNT(*) FROM transfers t WHERE $whereSql");
$st->execute($params);
$totalTr = (int)$st->fetchColumn();
$pg = paginate($totalTr, 15);
$st = $pdo->prepare("SELECT t.*, wf.code AS from_code, wt.code AS to_code FROM transfers t JOIN warehouses wf ON wf.id=t.from_warehouse_id JOIN warehouses wt ON wt.id=t.to_warehouse_id WHERE $whereSql ORDER BY t.id DESC LIMIT ? OFFSET ?");
$st->execute([...$params, $pg['per'], $pg['offset']]);
$rows = $st->fetchAll();

page_head('Transfer Antar Gudang', 'Mutasi stok antar lokasi: Draft → Dikirim → Diterima, agar selisih antar gudang selalu terlacak.',
    '<a class="btn btn-primary" href="index.php?page=transfers&action=create">+ Transfer Baru</a>');
?>
<form class="filters" method="get" action="index.php">
  <input type="hidden" name="page" value="transfers">
  <div class="field"><label for="status">Status</label>
    <select id="status" name="status"><option value="">Semua status</option>
    <?php foreach (['draft'=>'Draft','sent'=>'Dalam Perjalanan','received'=>'Selesai Diterima','cancelled'=>'Dibatalkan'] as $v=>$lab) : ?><option value="<?= e($v) ?>"<?= $statusF === $v ? ' selected' : '' ?>><?= e($lab) ?></option><?php endforeach; ?>
    </select></div>
  <button class="btn btn-primary" type="submit">Tampilkan</button>
  <?php if ($statusF) : ?><a class="btn btn-outline" href="index.php?page=transfers">Reset</a><?php endif; ?>
</form>
<section class="card">
  <div class="flex" style="justify-content:space-between"><h3 style="margin:0">Daftar Transfer</h3><span class="muted small"><?= number_format($totalTr, 0, ',', '.') ?> transfer</span></div>
  <div class="table-wrap mt"><table>
    <thead><tr><th>Kode</th><th>Rute</th><th>Dibuat</th><th>Dikirim</th><th>Diterima</th><th class="center">Status</th><th class="num">Aksi</th></tr></thead>
    <tbody>
    <?php if (!$rows) : ?><tr><td colspan="7"><div class="empty"><?= icon('swap') ?><p>Belum ada transfer gudang.<br><a href="index.php?page=transfers&action=create">Buat transfer pertama →</a></p></div></td></tr><?php endif; ?>
    <?php foreach ($rows as $r) : ?>
      <tr><td><a href="index.php?page=transfers&action=view&id=<?= (int)$r['id'] ?>"><strong><?= e($r['code']) ?></strong></a></td>
      <td><?= e($r['from_code']) ?> → <?= e($r['to_code']) ?></td><td class="small"><?= e(fmt_datetime($r['created_at'])) ?></td>
      <td class="small"><?= e(fmt_datetime($r['sent_at'])) ?></td><td class="small"><?= e(fmt_datetime($r['received_at'])) ?></td>
      <td class="center"><?= status_badge($r['status']) ?></td>
      <td><div class="row-actions"><a class="btn btn-sm btn-outline" href="index.php?page=transfers&action=view&id=<?= (int)$r['id'] ?>">Detail</a></div></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= pagination_links($pg, array_filter(['page' => 'transfers', 'status' => $statusF])) ?>
</section>
