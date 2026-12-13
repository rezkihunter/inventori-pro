<?php
declare(strict_types=1);
$pdo = db();

$productId = (int)($_GET['product_id'] ?? 0);
$warehouseId = (int)($_GET['gudang'] ?? 0);
$typeF = get_str('type');
$from = get_str('dari');
$to = get_str('sampai');

$where = ['1=1'];
$params = [];
if ($productId > 0) { $where[] = 'm.product_id=?'; $params[] = $productId; }
if ($warehouseId > 0) { $where[] = 'm.warehouse_id=?'; $params[] = $warehouseId; }
if ($typeF !== '' && in_array($typeF, ['opening','in','out','transfer_in','transfer_out','adjustment','opname'], true)) { $where[] = 'm.type=?'; $params[] = $typeF; }
if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 'DATE(m.created_at) >= ?'; $params[] = $from; }
if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $where[] = 'DATE(m.created_at) <= ?'; $params[] = $to; }
$whereSql = implode(' AND ', $where);

if (get_str('export') === '1') {
    $st = $pdo->prepare("SELECT m.created_at, p.sku, p.name AS prod_name, w.code AS wh_code, m.type, m.qty_change, m.qty_before, m.qty_after, m.batch_no, m.expiry_date, m.reference_type, m.reference_id, m.note, u.username
                         FROM stock_movements m JOIN products p ON p.id=m.product_id JOIN warehouses w ON w.id=m.warehouse_id LEFT JOIN users u ON u.id=m.user_id
                         WHERE $whereSql ORDER BY m.created_at ASC, m.id ASC LIMIT 10000");
    $st->execute($params);
    $rowsOut = [];
    foreach ($st->fetchAll() as $r) {
        $rowsOut[] = [$r['created_at'], $r['sku'], $r['prod_name'], $r['wh_code'], $r['type'], $r['qty_change'], $r['qty_before'], $r['qty_after'], $r['batch_no'] ?? '', $r['expiry_date'] ?? '', trim(($r['reference_type'] ?? '') . ' ' . ($r['reference_id'] ?? '')), $r['note'] ?? '', $r['username'] ?? ''];
    }
    export_csv('kartu-stok-' . date('Ymd-His') . '.csv', ['Waktu', 'SKU', 'Produk', 'Gudang', 'Jenis', 'Perubahan', 'Qty Sebelum', 'Qty Sesudah', 'Batch', 'Kedaluwarsa', 'Referensi', 'Keterangan', 'Oleh'], $rowsOut);
}

$st = $pdo->prepare("SELECT COUNT(*) FROM stock_movements m WHERE $whereSql");
$st->execute($params);
$totalMov = (int)$st->fetchColumn();
$pg = paginate($totalMov, 20);
$st = $pdo->prepare("SELECT m.*, p.name AS prod_name, p.sku, w.code AS wh_code, u.username FROM stock_movements m JOIN products p ON p.id=m.product_id JOIN warehouses w ON w.id=m.warehouse_id LEFT JOIN users u ON u.id=m.user_id WHERE $whereSql ORDER BY m.id DESC LIMIT ? OFFSET ?");
$st->execute([...$params, $pg['per'], $pg['offset']]);
$rows = $st->fetchAll();

$products = $pdo->query("SELECT * FROM products ORDER BY name ASC")->fetchAll();
$warehouses = $pdo->query("SELECT * FROM warehouses ORDER BY name ASC")->fetchAll();
$typeLabel = ['opening'=>'Stok Awal','in'=>'Masuk','out'=>'Keluar','transfer_in'=>'Transfer Masuk','transfer_out'=>'Transfer Keluar','adjustment'=>'Penyesuaian','opname'=>'Opname'];

$summary = null;
if ($productId > 0) {
    $st = $pdo->prepare("SELECT p.name,p.sku,u.symbol, COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.product_id=p.id),0) AS total_qty FROM products p LEFT JOIN units u ON u.id=p.unit_id WHERE p.id=?");
    $st->execute([$productId]);
    $summary = $st->fetch();
    $st = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN qty_change>0 THEN qty_change ELSE 0 END),0) AS masuk, COALESCE(SUM(CASE WHEN qty_change<0 THEN -qty_change ELSE 0 END),0) AS keluar FROM stock_movements WHERE product_id=?" . ($warehouseId ? " AND warehouse_id=$warehouseId" : ''));
    $st->execute([$productId]);
    $summary = array_merge($summary ?? [], $st->fetch() ?? []);
}

page_head('Kartu Stok & Mutasi', 'Buku besar persediaan: setiap perubahan stok tercatat dengan posisi sebelum–sesudah, pengguna, dan referensinya. Filter produk untuk kartu stok per item.',
    '<a class="btn btn-outline" href="index.php?page=movements&export=1' . ($productId ? '&product_id=' . $productId : '') . ($warehouseId ? '&gudang=' . $warehouseId : '') . ($typeF ? '&type=' . e(urlencode($typeF)) : '') . ($from ? '&dari=' . e(urlencode($from)) : '') . ($to ? '&sampai=' . e(urlencode($to)) : '') . '">⇩ Ekspor CSV</a>');
?>

<?php if ($summary) : ?>
<div class="card flex" style="justify-content:space-between">
  <div><strong style="font-size:16px"><?= e($summary['name']) ?></strong> <span class="muted">(<?= e($summary['sku']) ?>)</span><br>
  <small class="muted">Stok total saat ini: <strong style="color:var(--ink)"><?= fmt_qty((float)$summary['total_qty']) ?> <?= e($summary['symbol'] ?? '') ?></strong> · Total masuk tercatat: <?= fmt_qty((float)$summary['masuk']) ?> · Total keluar: <?= fmt_qty((float)$summary['keluar']) ?></small></div>
  <div class="flex"><a class="btn btn-sm btn-outline" href="index.php?page=products&action=edit&id=<?= $productId ?>">Ubah Produk</a><a class="btn btn-sm btn-outline" href="index.php?page=labels&ids[]=<?= $productId ?>">Cetak Label</a></div>
</div>
<?php endif; ?>

<form class="filters" method="get" action="index.php">
  <input type="hidden" name="page" value="movements">
  <div class="field grow"><label for="product_id">Produk (kartu stok per item)</label>
    <select id="product_id" name="product_id"><option value="0">Semua produk</option>
    <?php foreach ($products as $p) : ?><option value="<?= (int)$p['id'] ?>"<?= $productId === (int)$p['id'] ? ' selected' : '' ?>><?= e($p['name'] . ' (' . $p['sku'] . ')') ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="gudang">Gudang</label>
    <select id="gudang" name="gudang"><option value="0">Semua gudang</option>
    <?php foreach ($warehouses as $w) : ?><option value="<?= (int)$w['id'] ?>"<?= $warehouseId === (int)$w['id'] ? ' selected' : '' ?>><?= e($w['code'] . ' — ' . $w['name']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="type">Jenis Mutasi</label>
    <select id="type" name="type"><option value="">Semua jenis</option>
    <?php foreach ($typeLabel as $v => $lab) : ?><option value="<?= e($v) ?>"<?= $typeF === $v ? ' selected' : '' ?>><?= e($lab) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="dari">Dari Tanggal</label><input type="date" id="dari" name="dari" value="<?= e($from) ?>"></div>
  <div class="field"><label for="sampai">Sampai Tanggal</label><input type="date" id="sampai" name="sampai" value="<?= e($to) ?>"></div>
  <button class="btn btn-primary" type="submit">Tampilkan</button>
  <?php if ($productId || $warehouseId || $typeF || $from || $to) : ?><a class="btn btn-outline" href="index.php?page=movements">Reset</a><?php endif; ?>
</form>

<section class="card">
  <div class="flex" style="justify-content:space-between"><h3 style="margin:0">Riwayat Mutasi</h3><span class="muted small"><?= number_format($totalMov, 0, ',', '.') ?> catatan</span></div>
  <div class="table-wrap mt"><table>
    <thead><tr><th>Waktu</th><th>Produk</th><th>Gudang</th><th>Jenis</th><th class="num">Perubahan</th><th class="num">Posisi Stok</th><th>Batch / Exp.</th><th>Referensi</th><th>Oleh</th><th>Keterangan</th></tr></thead>
    <tbody>
    <?php if (!$rows) : ?><tr><td colspan="10"><div class="empty">Tidak ada mutasi yang cocok dengan filter.</div></td></tr><?php endif; ?>
    <?php foreach ($rows as $m) : ?>
      <tr>
        <td class="small muted" style="white-space:nowrap"><?= e(fmt_datetime($m['created_at'])) ?></td>
        <td><a href="index.php?page=movements&product_id=<?= (int)$m['product_id'] ?>"><strong><?= e($m['prod_name']) ?></strong></a><br><small class="muted"><?= e($m['sku']) ?></small></td>
        <td><?= e($m['wh_code']) ?></td>
        <td><span class="badge badge-plain"><?= e($typeLabel[$m['type']] ?? $m['type']) ?></span></td>
        <td class="num" style="font-weight:800;color:<?= (float)$m['qty_change'] >= 0 ? 'var(--primary)' : 'var(--amber)' ?>"><?= (float)$m['qty_change'] > 0 ? '+' : '' ?><?= fmt_qty((float)$m['qty_change']) ?></td>
        <td class="num small muted"><?= fmt_qty((float)$m['qty_before']) ?> → <strong style="color:var(--ink)"><?= fmt_qty((float)$m['qty_after']) ?></strong></td>
        <td class="small"><?= e($m['batch_no'] ?? '-') ?><?= $m['expiry_date'] ? '<br><span class="muted">Exp ' . e(fmt_date($m['expiry_date'])) . '</span>' : '' ?></td>
        <td class="small muted"><?= e(trim(($m['reference_type'] ?? '') . ' ' . ($m['reference_id'] ?? ''))) ?: '-' ?></td>
        <td class="small"><?= e($m['username'] ?? '-') ?></td>
        <td class="small"><?= e($m['note'] ?? '-') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?= pagination_links($pg, array_filter(['page' => 'movements', 'product_id' => $productId ?: null, 'gudang' => $warehouseId ?: null, 'type' => $typeF, 'dari' => $from, 'sampai' => $to])) ?>
</section>
