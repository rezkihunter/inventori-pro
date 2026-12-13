<?php
declare(strict_types=1);
require_can(['admin', 'manager']);
$pdo = db();

$q = get_str('q');
$where = ['1=1']; $params = [];
if ($q !== '') { $where[] = '(a.username LIKE ? OR a.action LIKE ? OR a.detail LIKE ? OR a.entity LIKE ?)'; $params = ['%' . $q . '%', '%' . $q . '%', '%' . $q . '%', '%' . $q . '%']; }
$whereSql = implode(' AND ', $where);

if (get_str('export') === '1') {
    $st = $pdo->prepare("SELECT a.created_at,a.username,a.action,a.entity,a.entity_id,a.detail,a.ip_address FROM audit_logs a WHERE $whereSql ORDER BY a.id DESC LIMIT 10000");
    $st->execute($params);
    export_csv('audit-log-' . date('Ymd-His') . '.csv', ['Waktu', 'Username', 'Aksi', 'Entitas', 'ID Entitas', 'Detail', 'IP'], $st->fetchAll());
}

$st = $pdo->prepare("SELECT COUNT(*) FROM audit_logs a WHERE $whereSql");
$st->execute($params);
$totalLog = (int)$st->fetchColumn();
$pg = paginate($totalLog, 25);
$st = $pdo->prepare("SELECT a.* FROM audit_logs a WHERE $whereSql ORDER BY a.id DESC LIMIT ? OFFSET ?");
$st->execute([...$params, $pg['per'], $pg['offset']]);
$rows = $st->fetchAll();

page_head('Audit Log', 'Jejak aktivitas pengguna: login, CRUD master, semua mutasi stok, PO, transfer, dan opname. Gunakan untuk penelusuran bila ada selisih stok.',
    '<a class="btn btn-outline" href="index.php?page=audit&export=1' . ($q ? '&q=' . e(urlencode($q)) : '') . '">⇩ Ekspor CSV</a>');
?>
<form class="filters" method="get" action="index.php">
  <input type="hidden" name="page" value="audit">
  <div class="field grow"><label for="q">Cari username / aksi / detail</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="misal: stock_out, operator, PO/2026…"></div>
  <button class="btn btn-primary" type="submit">Cari</button>
  <?php if ($q) : ?><a class="btn btn-outline" href="index.php?page=audit">Reset</a><?php endif; ?>
</form>
<section class="card">
  <div class="flex" style="justify-content:space-between"><h3 style="margin:0">Catatan Audit</h3><span class="muted small"><?= number_format($totalLog, 0, ',', '.') ?> catatan</span></div>
  <div class="table-wrap mt"><table><thead><tr><th>Waktu</th><th>Pengguna</th><th>Aksi</th><th>Entitas</th><th>Detail</th><th>IP</th></tr></thead><tbody>
  <?php if (!$rows) : ?><tr><td colspan="6"><div class="empty">Tidak ada catatan audit yang cocok.</div></td></tr><?php endif; ?>
  <?php foreach ($rows as $r) : ?>
    <tr><td class="small muted" style="white-space:nowrap"><?= e(fmt_datetime($r['created_at'])) ?></td>
    <td><strong><?= e($r['username'] ?? '-') ?></strong></td>
    <td><span class="badge badge-plain"><?= e($r['action']) ?></span></td>
    <td class="small"><?= e($r['entity'] ?? '-') ?><?= $r['entity_id'] ? '<br><span class="muted">#' . e($r['entity_id']) . '</span>' : '' ?></td>
    <td class="small"><?= e($r['detail'] ?? '-') ?></td>
    <td class="small muted"><?= e($r['ip_address'] ?? '-') ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?= pagination_links($pg, array_filter(['page' => 'audit', 'q' => $q])) ?>
</section>
