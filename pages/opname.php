<?php
declare(strict_types=1);
require_can(['admin', 'manager', 'operator']);
$pdo = db();
$user = current_user();
$actionGet = get_str('action');
$canApprove = can(['admin', 'manager']);

// ===== POST =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = post_str('action');

    if ($act === 'create') {
        $wid = post_int('warehouse_id');
        $date = post_str('session_date') ?: date('Y-m-d');
        $note = post_str('note');
        try {
            if ($wid <= 0) throw new RuntimeException('Pilih gudang yang akan di-opname.');
            $st = $pdo->prepare("SELECT COUNT(*) FROM warehouses WHERE id=? AND aktif=1");
            $st->execute([$wid]);
            if (!(int)$st->fetchColumn()) throw new RuntimeException('Gudang tidak ditemukan / nonaktif.');
            $pdo->beginTransaction();
            $code = next_code($pdo, 'opname_sessions', 'OPN');
            $pdo->prepare("INSERT INTO opname_sessions (code,warehouse_id,session_date,status,note,created_by) VALUES (?,?,?,?,?,?)")
                ->execute([$code, $wid, $date, 'open', $note ?: null, (int)$user['id']]);
            $sid = (int)$pdo->lastInsertId();
            $prods = $pdo->query("SELECT p.id, COALESCE((SELECT s.qty FROM stocks s WHERE s.product_id=p.id AND s.warehouse_id=$wid),0) AS sys_qty FROM products p WHERE p.aktif=1 ORDER BY p.name ASC")->fetchAll();
            $ins = $pdo->prepare("INSERT INTO opname_items (session_id,product_id,system_qty,physical_qty,difference) VALUES (?,?,?, ?,0)");
            foreach ($prods as $p) {
                $ins->execute([$sid, (int)$p['id'], (float)$p['sys_qty'], (float)$p['sys_qty']]);
            }
            $pdo->commit();
            audit('create_opname', 'opname_sessions', (string)$sid, $code);
            flash('success', 'Sesi opname <strong>' . e($code) . '</strong> dibuat. Tim lapangan menghitung fisik tiap produk, isi kolom <em>Hasil Fisik</em>, lalu simpan &amp; ajukan.');
            redirect('index.php?page=opname&action=view&id=' . $sid);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', e($ex->getMessage()));
            back('index.php?page=opname&action=create');
        }
    }

    $sid = post_int('id');
    if ($sid > 0 && in_array($act, ['save_count', 'approve', 'cancel'], true)) {
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT * FROM opname_sessions WHERE id=? FOR UPDATE");
            $st->execute([$sid]);
            $sess = $st->fetch();
            if (!$sess) throw new RuntimeException('Sesi opname tidak ditemukan.');
            if (in_array($sess['status'], ['approved', 'cancelled'], true)) throw new RuntimeException('Sesi ini sudah ' . ($sess['status'] === 'approved' ? 'disetujui' : 'dibatalkan') . ' dan tidak dapat diubah.');

            if ($act === 'save_count') {
                $phys = $_POST['physical'] ?? [];
                $notes = $_POST['notes'] ?? [];
                $stItems = $pdo->prepare("SELECT * FROM opname_items WHERE session_id=?");
                $stItems->execute([$sid]);
                foreach ($stItems->fetchAll() as $it) {
                    $raw = $phys[$it['id']] ?? null;
                    if ($raw === null || $raw === '') continue;
                    if (!is_numeric($raw) || (float)$raw < 0) throw new RuntimeException('Hasil hitung fisik tidak boleh negatif.');
                    $pv = (float)$raw;
                    $pdo->prepare("UPDATE opname_items SET physical_qty=?, difference=?, note=? WHERE id=?")
                        ->execute([$pv, $pv - (float)$it['system_qty'], trim((string)($notes[$it['id']] ?? '')) ?: null, $it['id']]);
                }
                $pdo->prepare("UPDATE opname_sessions SET status='reviewed' WHERE id=?")->execute([$sid]);
                audit('count_opname', 'opname_sessions', (string)$sid, $sess['code'] . ' disimpan (reviewed)');
                $pdo->commit();
                flash('success', 'Hasil hitung sesi <strong>' . e($sess['code']) . '</strong> tersimpan. Periksa kolom Selisih, lalu mohon manajer menyetujui penyesuaian stok.');
                redirect('index.php?page=opname&action=view&id=' . $sid);
            }

            if ($act === 'approve') {
                if (!$canApprove) throw new RuntimeException('Hanya Administrator / Manajer yang dapat menyetujui penyesuaian opname.');
                // Terapkan angka fisik yang sedang tampil di form persetujuan ini (bila manajer mengubahnya tepat sebelum menyetujui).
                if (isset($_POST['physical']) && is_array($_POST['physical'])) {
                    $physA = $_POST['physical']; $notesA = $_POST['notes'] ?? [];
                    $stAll = $pdo->prepare("SELECT * FROM opname_items WHERE session_id=?");
                    $stAll->execute([$sid]);
                    foreach ($stAll->fetchAll() as $it) {
                        $raw = $physA[$it['id']] ?? null;
                        if ($raw === null || $raw === '') continue;
                        if (!is_numeric($raw) || (float)$raw < 0) throw new RuntimeException('Hasil hitung fisik tidak boleh negatif.');
                        $pv = (float)$raw;
                        $pdo->prepare("UPDATE opname_items SET physical_qty=?, difference=?, note=? WHERE id=?")
                            ->execute([$pv, $pv - (float)$it['system_qty'], trim((string)($notesA[$it['id']] ?? '')) ?: ($it['note'] ?? null), $it['id']]);
                    }
                }
                $stItems = $pdo->prepare("SELECT oi.*, p.name AS prod_name FROM opname_items oi JOIN products p ON p.id=oi.product_id WHERE oi.session_id=? AND oi.difference != 0");
                $stItems->execute([$sid]);
                foreach ($stItems->fetchAll() as $it) {
                    move_stock($pdo, (int)$it['product_id'], (int)$sess['warehouse_id'], (float)$it['difference'], 'opname', 'opname_session', $sid, 'Opname ' . $sess['code'] . ($it['note'] ? ' — ' . $it['note'] : ''), (int)$user['id'], '', null, 0);
                }
                $pdo->prepare("UPDATE opname_sessions SET status='approved', approved_by=?, approved_at=NOW() WHERE id=?")->execute([(int)$user['id'], $sid]);
                audit('approve_opname', 'opname_sessions', (string)$sid, $sess['code'] . ' disetujui, stok disesuaikan');
                $pdo->commit();
                flash('success', 'Opname <strong>' . e($sess['code']) . '</strong> disetujui. Stok sistem kini sama dengan hasil hitung fisik dan selisihnya tercatat di kartu stok.');
                redirect('index.php?page=opname&action=view&id=' . $sid);
            }

            // cancel
            $pdo->prepare("UPDATE opname_sessions SET status='cancelled' WHERE id=?")->execute([$sid]);
            audit('cancel_opname', 'opname_sessions', (string)$sid, $sess['code']);
            $pdo->commit();
            flash('success', 'Sesi opname <strong>' . e($sess['code']) . '</strong> dibatalkan (tidak ada penyesuaian stok).');
            redirect('index.php?page=opname');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', e($ex->getMessage()));
            back('index.php?page=opname&action=view&id=' . $sid);
        }
    }
    redirect('index.php?page=opname');
}

// ===== Detail =====
if ($actionGet === 'view') {
    $sid = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare("SELECT os.*, w.code AS wh_code, w.name AS wh_name FROM opname_sessions os JOIN warehouses w ON w.id=os.warehouse_id WHERE os.id=?");
    $st->execute([$sid]);
    $sess = $st->fetch();
    if (!$sess) { flash('error', 'Sesi opname tidak ditemukan.'); redirect('index.php?page=opname'); }
    $st = $pdo->prepare("SELECT oi.*, p.name AS prod_name, p.sku, u.symbol FROM opname_items oi JOIN products p ON p.id=oi.product_id LEFT JOIN units u ON u.id=p.unit_id WHERE oi.session_id=? ORDER BY p.name ASC");
    $st->execute([$sid]);
    $items = $st->fetchAll();
    $diffCount = 0; $diffAbs = 0;
    foreach ($items as $it) { if ((float)$it['difference'] != 0) { $diffCount++; $diffAbs += abs((float)$it['difference']); } }
    $editable = in_array($sess['status'], ['open', 'reviewed'], true);

    page_head('Stock Opname — ' . $sess['code'], $sess['wh_code'] . ' · ' . $sess['wh_name'] . ' · ' . fmt_date($sess['session_date']) . ($sess['note'] ? ' · ' . $sess['note'] : ''),
        '<a class="btn btn-outline" href="index.php?page=opname">← Semua Sesi</a>');
    ?>
<div class="card">
  <div class="flex" style="justify-content:space-between;flex-wrap:wrap">
    <div><h3 style="margin:0">Hasil Hitung Fisik vs Sistem</h3><p class="card-sub" style="margin-bottom:0"><?= $diffCount ?> produk berselisih (total absolut <?= fmt_qty($diffAbs) ?> unit) · sesi <?= e($sess['status']) ?></p></div>
    <?= status_badge($sess['status']) ?>
  </div>

  <?php if ($sess['status'] === 'approved') : ?>
    <div class="alert alert-info mt">✓ Opname ini sudah disetujui. Penyesuaian stok telah diterapkan ke kartu stok gudang ini.</div>
  <?php elseif ($sess['status'] === 'cancelled') : ?>
    <div class="alert alert-error mt">Sesi ini dibatalkan dan tidak mengubah stok.</div>
  <?php elseif ($sess['status'] === 'reviewed') : ?>
    <div class="alert alert-warn mt">Hasil hitung sudah disimpan (<strong>Ditinjau</strong>). Periksa selisih di bawah — Manajer dapat langsung menyetujui penyesuaian stok, atau tim masih dapat mengubah angka fisik lalu Simpan lagi.</div>
  <?php else : ?>
    <div class="alert alert-info mt">Isi kolom <strong>Hasil Fisik</strong> sesuai jumlah nyata di rak, lalu klik Simpan. Nilai awal terisi sama dengan stok sistem agar produk yang tidak berubah tidak perlu diedit.</div>
  <?php endif; ?>

  <form method="post" action="index.php?page=opname" id="opnameForm">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $sid ?>">
    <div class="table-wrap mt"><table>
      <thead><tr><th>Produk</th><th class="num">Stok Sistem</th><th style="width:190px">Hasil Fisik <?= $editable ? '<span class="req">*</span>' : '' ?></th><th class="num">Selisih</th><th style="width:220px">Catatan</th></tr></thead>
      <tbody>
      <?php foreach ($items as $it) : $diff = (float)$it['difference']; ?>
        <tr>
          <td><strong><?= e($it['prod_name']) ?></strong><br><small class="muted"><?= e($it['sku']) ?></small></td>
          <td class="num"><?= fmt_qty((float)$it['system_qty']) ?> <?= e($it['symbol'] ?? '') ?></td>
          <td><?php if ($editable) : ?><input type="number" name="physical[<?= (int)$it['id'] ?>]" class="phys-input" data-system="<?= e($it['system_qty']) ?>" min="0" step="any" value="<?= fmt_qty((float)$it['physical_qty']) ?>"><?php else : ?><?= fmt_qty((float)$it['physical_qty']) ?> <?= e($it['symbol'] ?? '') ?><?php endif; ?></td>
          <td class="num diff-cell" style="font-weight:800;color:<?= $diff > 0 ? 'var(--primary)' : ($diff < 0 ? 'var(--red)' : 'var(--muted)') ?>"><?= $diff > 0 ? '+' : '' ?><?= fmt_qty($diff) ?></td>
          <td><?php if ($editable) : ?><input type="text" name="notes[<?= (int)$it['id'] ?>]" value="<?= e($it['note'] ?? '') ?>" placeholder="misal: rusak, salah rak…"><?php else : ?><?= e($it['note'] ?? '-') ?><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>

    <?php if ($editable) : ?>
      <div class="flex mt">
        <button class="btn btn-primary" type="submit" name="action" value="save_count">✓ Simpan Hasil Hitung</button>
        <?php if ($canApprove && $sess['status'] === 'reviewed') : ?>
          <button class="btn btn-blue js-confirm" type="submit" name="action" value="approve" data-confirm="Setujui opname ini? Stok sistem akan disesuaikan ke hasil hitung fisik. Pastikan hasil hitung yang terakhir disimpan sudah benar.">Setujui &amp; Sesuaikan Stok</button>
        <?php elseif ($canApprove) : ?>
          <span class="small muted">Simpan hasil hitung terlebih dahulu, lalu tombol persetujuan akan muncul.</span>
        <?php else : ?>
          <span class="small muted">Persetujuan penyesuaian dilakukan Administrator/Manajer setelah hasil tersimpan.</span>
        <?php endif; ?>
        <button class="btn btn-danger js-confirm" type="submit" name="action" value="cancel" data-confirm="Batalkan sesi opname ini? Tidak ada stok yang diubah.">Batalkan Sesi</button>
      </div>
    <?php endif; ?>
  </form>
</div>
<script>
  // Perbarui selisih secara langsung saat angka fisik diubah (belum tersimpan ke server)
  document.querySelectorAll('.phys-input').forEach(function (inp) {
    inp.addEventListener('input', function () {
      var sys = parseFloat(inp.dataset.system || '0');
      var v = parseFloat(inp.value);
      var cell = inp.closest('tr').querySelector('.diff-cell');
      if (cell) {
        if (isNaN(v)) { cell.textContent = '—'; return; }
        var d = Math.round((v - sys) * 1000) / 1000;
        cell.textContent = (d > 0 ? '+' : '') + d;
        cell.style.color = d > 0 ? 'var(--primary)' : (d < 0 ? 'var(--red)' : 'var(--muted)');
      }
    });
  });
</script>
    <?php
    return;
}

// ===== Form buat sesi =====
if ($actionGet === 'create') {
    $warehouses = $pdo->query("SELECT * FROM warehouses WHERE aktif=1 ORDER BY name ASC")->fetchAll();
    page_head('Buat Sesi Stock Opname', 'Satu sesi untuk satu gudang pada satu tanggal. Semua produk aktif di gudang itu akan dibuatkan baris hitungnya.');
    ?>
<section class="card">
  <form method="post" action="index.php?page=opname">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <div class="form-grid">
      <div class="field"><label for="warehouse_id">Gudang yang Di-opname <span class="req">*</span></label>
        <select id="warehouse_id" name="warehouse_id" required><option value="">— Pilih gudang —</option>
        <?php foreach ($warehouses as $w) : ?><option value="<?= (int)$w['id'] ?>"><?= e($w['code'] . ' — ' . $w['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="session_date">Tanggal Opname</label><input type="date" id="session_date" name="session_date" value="<?= e(date('Y-m-d')) ?>"></div>
      <div class="field span2"><label for="note">Catatan</label><input type="text" id="note" name="note" placeholder="misal: Opname akhir bulan Juni 2026"></div>
    </div>
    <div class="flex mt"><button class="btn btn-primary" type="submit">✓ Buat Sesi &amp; Mulai Hitung</button><a class="btn btn-outline" href="index.php?page=opname">Batal</a></div>
  </form>
</section>
    <?php
    return;
}

// ===== Daftar sesi =====
$sessions = $pdo->query("SELECT os.*, w.code AS wh_code, w.name AS wh_name,
                                (SELECT COUNT(*) FROM opname_items oi WHERE oi.session_id=os.id AND oi.difference != 0) AS diff_count,
                                (SELECT COUNT(*) FROM opname_items oi WHERE oi.session_id=os.id) AS item_count,
                                (SELECT COALESCE(SUM(ABS(oi.difference)),0) FROM opname_items oi WHERE oi.session_id=os.id) AS diff_abs
                         FROM opname_sessions os JOIN warehouses w ON w.id=os.warehouse_id ORDER BY os.id DESC LIMIT 50")->fetchAll();

page_head('Stock Opname', 'Hitung fisik dibandingkan stok sistem — selisih yang disetujui manajer otomatis menjadi penyesuaian pada kartu stok.',
    '<a class="btn btn-primary" href="index.php?page=opname&action=create">+ Sesi Opname Baru</a>');
?>
<section class="card">
  <h3>Sesi Opname</h3>
  <div class="table-wrap mt"><table>
    <thead><tr><th>Kode</th><th>Gudang</th><th>Tanggal</th><th>Item</th><th>Produk Berselisih</th><th class="center">Status</th><th class="num">Aksi</th></tr></thead>
    <tbody>
    <?php if (!$sessions) : ?><tr><td colspan="7"><div class="empty"><?= icon('clip') ?><p>Belum ada sesi opname.<br><a href="index.php?page=opname&action=create">Buat sesi pertama →</a></p></div></td></tr><?php endif; ?>
    <?php foreach ($sessions as $s) : ?>
      <tr><td><a href="index.php?page=opname&action=view&id=<?= (int)$s['id'] ?>"><strong><?= e($s['code']) ?></strong></a><br><small class="muted"><?= e($s['note'] ?? '') ?></small></td>
      <td><?= e($s['wh_code']) ?> — <?= e($s['wh_name']) ?></td><td><?= e(fmt_date($s['session_date'])) ?></td>
      <td><?= (int)$s['item_count'] ?></td>
      <td><?= (int)$s['diff_count'] ?> produk<br><small class="muted">total selisih absolut <?= fmt_qty((float)$s['diff_abs']) ?></small></td>
      <td class="center"><?= status_badge($s['status']) ?></td>
      <td><div class="row-actions"><a class="btn btn-sm btn-outline" href="index.php?page=opname&action=view&id=<?= (int)$s['id'] ?>"><?= $s['status'] === 'open' ? 'Mulai Hitung' : 'Detail' ?></a></div></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
</section>
