<?php
declare(strict_types=1);
/**
 * CRUD generik master data: kategori, satuan, gudang, supplier, pelanggan/departemen.
 * Jenis ditentukan dari ?page= (categories|units|warehouses|suppliers|customers).
 */
$pdo = db();
$type = get_str('page', 'categories');
$canWrite = can(['admin', 'manager', 'operator']);

$cfgs = [
    'categories' => [
        'table' => 'categories', 'singular' => 'Kategori', 'plural' => 'Kategori Produk',
        'desc' => 'Pengelompokan produk untuk laporan nilai persediaan per kategori.',
        'fields' => [
            ['name', 'Nama Kategori', 'text', true],
            ['description', 'Keterangan', 'text', false],
        ],
        'cols' => ['name', 'description'],
        'search' => ['name', 'description'],
        'refCheck' => ["SELECT COUNT(*) FROM products WHERE category_id=?", 'Kategori ini masih dipakai produk. Pindahkan produk ke kategori lain terlebih dahulu.'],
    ],
    'units' => [
        'table' => 'units', 'singular' => 'Satuan', 'plural' => 'Satuan Produk',
        'desc' => 'Satuan ukur produk: pcs, unit, box, rim, kg, liter, dan sebagainya.',
        'fields' => [
            ['name', 'Nama Satuan', 'text', true],
            ['symbol', 'Simbol (singkatan)', 'text', true],
        ],
        'cols' => ['name', 'symbol'],
        'search' => ['name', 'symbol'],
        'refCheck' => ["SELECT COUNT(*) FROM products WHERE unit_id=?", 'Satuan ini masih dipakai produk.'],
    ],
    'warehouses' => [
        'table' => 'warehouses', 'singular' => 'Gudang', 'plural' => 'Gudang / Lokasi',
        'desc' => 'Lokasi penyimpanan. Stok dicatat terpisah per gudang dan bisa ditransfer antar gudang.',
        'fields' => [
            ['code', 'Kode Gudang', 'text', true],
            ['name', 'Nama Gudang', 'text', true],
            ['address', 'Alamat', 'text', false],
            ['pic', 'Penanggung Jawab', 'text', false],
            ['phone', 'Telepon PIC', 'text', false],
        ],
        'cols' => ['code', 'name', 'address', 'pic', 'phone'],
        'search' => ['code', 'name', 'pic'],
        'refCheck' => ["SELECT COUNT(*) FROM stocks WHERE warehouse_id=?", 'Gudang ini masih memiliki catatan stok. Nonaktifkan saja gudang ini bila tidak dipakai lagi.'],
    ],
    'suppliers' => [
        'table' => 'suppliers', 'singular' => 'Supplier', 'plural' => 'Supplier',
        'desc' => 'Mitra pemasok untuk Purchase Order (PO) dan penerimaan barang.',
        'fields' => [
            ['name', 'Nama Supplier', 'text', true],
            ['company', 'Nama Perusahaan', 'text', false],
            ['pic', 'Kontak / PIC', 'text', false],
            ['phone', 'Telepon', 'text', false],
            ['email', 'Email', 'email', false],
            ['address', 'Alamat', 'text', false],
            ['payment_term', 'Syarat Pembayaran', 'text', false],
        ],
        'cols' => ['name', 'company', 'pic', 'phone', 'email', 'payment_term'],
        'search' => ['name', 'company', 'pic', 'email'],
        'refCheck' => ["SELECT COUNT(*) FROM purchase_orders WHERE supplier_id=?", 'Supplier ini sudah memiliki Purchase Order dan tidak dapat dihapus. Nonaktifkan bila tidak lagi bekerja sama.'],
    ],
    'customers' => [
        'table' => 'customers', 'singular' => 'Pelanggan/Departemen', 'plural' => 'Pelanggan / Departemen',
        'desc' => 'Tujuan barang keluar: pelanggan eksternal maupun departemen internal perusahaan.',
        'fields' => [
            ['name', 'Nama', 'text', true],
            ['type', 'Jenis', 'select_customer_type', true],
            ['pic', 'Kontak / PIC', 'text', false],
            ['phone', 'Telepon', 'text', false],
            ['address', 'Alamat', 'text', false],
        ],
        'cols' => ['name', 'type', 'pic', 'phone'],
        'search' => ['name', 'pic'],
        'refCheck' => null,
    ],
];

if (!isset($cfgs[$type])) {
    $type = 'categories';
}
$cfg = $cfgs[$type];
$table = $cfg['table'];
$hasAktif = in_array($type, ['warehouses', 'suppliers', 'customers'], true);

// ---------- Aksi POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    require_can(['admin', 'manager', 'operator']);
    $action = post_str('action');
    $id = post_int('id');

    if ($action === 'delete' && $id > 0) {
        if (!empty($cfg['refCheck'])) {
            $st = $pdo->prepare($cfg['refCheck'][0]);
            $st->execute([$id]);
            if ((int)$st->fetchColumn() > 0) {
                flash('error', $cfg['refCheck'][1]);
                back('index.php?page=' . $type);
            }
        }
        $pdo->prepare("DELETE FROM `$table` WHERE id=?")->execute([$id]);
        audit('delete_' . $type, $table, (string)$id);
        flash('success', $cfg['singular'] . ' berhasil dihapus.');
        redirect('index.php?page=' . $type . (get_str('q') ? '&q=' . urlencode(get_str('q')) : ''));
    }

    if ($action === 'toggle' && $id > 0 && $hasAktif) {
        $pdo->prepare("UPDATE `$table` SET aktif = 1 - aktif WHERE id=?")->execute([$id]);
        audit('toggle_' . $type, $table, (string)$id);
        back('index.php?page=' . $type);
    }

    if ($action === 'save') {
        $values = [];
        $cols = [];
        foreach ($cfg['fields'] as [$key, $label, $ftype, $req]) {
            $v = ($ftype === 'select_customer_type') ? post_str($key, 'departemen') : post_str($key);
            if ($req && $v === '') {
                flash('error', $label . ' wajib diisi.');
                back('index.php?page=' . $type . '&action=' . ($id ? 'edit&id=' . $id : 'create'));
            }
            if ($ftype === 'email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                flash('error', $label . ' tidak valid.');
                back('index.php?page=' . $type . '&action=' . ($id ? 'edit&id=' . $id : 'create'));
            }
            $cols[] = $key;
            $values[] = $v === '' ? null : $v;
        }
        if ($hasAktif) {
            $cols[] = 'aktif';
            $values[] = isset($_POST['aktif']) ? 1 : 0;
        }
        try {
            if ($id > 0) {
                $set = implode(', ', array_map(fn($c) => "`$c`=?", $cols));
                $pdo->prepare("UPDATE `$table` SET $set WHERE id=?")->execute([...$values, $id]);
                audit('update_' . $type, $table, (string)$id);
                flash('success', $cfg['singular'] . ' berhasil diperbarui.');
            } else {
                $pdo->prepare("INSERT INTO `$table` (" . implode(',', array_map(fn($c) => "`$c`", $cols)) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")")
                    ->execute($values);
                $id = (int)$pdo->lastInsertId();
                audit('create_' . $type, $table, (string)$id);
                flash('success', $cfg['singular'] . ' baru berhasil ditambahkan.');
            }
        } catch (Throwable $ex) {
            flash('error', 'Gagal menyimpan: data dengan kode/nama tersebut kemungkinan sudah ada (harus unik).');
            back('index.php?page=' . $type);
        }
        redirect('index.php?page=' . $type);
    }
    redirect('index.php?page=' . $type);
}

// ---------- Form (tambah / ubah) ----------
$actionGet = get_str('action');
$edit = null;
if ($actionGet === 'edit') {
    $st = $pdo->prepare("SELECT * FROM `$table` WHERE id=?");
    $st->execute([(int)($_GET['id'] ?? 0)]);
    $edit = $st->fetch() ?: null;
}
$showForm = $canWrite && ($actionGet === 'create' || $actionGet === 'edit');

// ---------- Daftar ----------
$q = get_str('q');
$where = ['1=1'];
$params = [];
if ($q !== '') {
    $ors = [];
    foreach ($cfg['search'] as $c) {
        $ors[] = "`$c` LIKE ?";
        $params[] = '%' . $q . '%';
    }
    $where[] = '(' . implode(' OR ', $ors) . ')';
}
$whereSql = implode(' AND ', $where);
$st = $pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE $whereSql");
$st->execute($params);
$total = (int)$st->fetchColumn();
$pg = paginate($total, 15);
$st = $pdo->prepare("SELECT * FROM `$table` WHERE $whereSql ORDER BY id DESC LIMIT ? OFFSET ?");
$st->execute([...$params, $pg['per'], $pg['offset']]);
$rows = $st->fetchAll();

page_head($cfg['plural'], $cfg['desc'], $canWrite ? '<a class="btn btn-primary" href="index.php?page=' . $type . '&action=create">+ Tambah ' . e($cfg['singular']) . '</a>' : '');
?>

<?php if ($showForm) : ?>
<section class="card">
  <h3><?= $edit ? 'Ubah ' . e($cfg['singular']) : 'Tambah ' . e($cfg['singular']) ?></h3>
  <p class="card-sub">Isi formulir dengan benar, lalu simpan. Kolom bertanda <span style="color:var(--red)">*</span> wajib diisi.</p>
  <form method="post" action="index.php?page=<?= e($type) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-grid">
      <?php foreach ($cfg['fields'] as [$key, $label, $ftype, $req]) : ?>
        <div class="field">
          <label for="f_<?= e($key) ?>"><?= e($label) ?> <?= $req ? '<span class="req">*</span>' : '' ?></label>
          <?php if ($ftype === 'select_customer_type') : ?>
            <select id="f_<?= e($key) ?>" name="<?= e($key) ?>" required>
              <?php foreach (['departemen' => 'Departemen (internal)', 'customer' => 'Pelanggan (eksternal)', 'lainnya' => 'Lainnya'] as $v => $lab) : ?>
                <option value="<?= e($v) ?>"<?= (($edit[$key] ?? 'departemen') === $v) ? ' selected' : '' ?>><?= e($lab) ?></option>
              <?php endforeach; ?>
            </select>
          <?php else : ?>
            <input type="<?= e($ftype === 'email' ? 'email' : 'text') ?>" id="f_<?= e($key) ?>" name="<?= e($key) ?>" <?= $req ? 'required' : '' ?> value="<?= e($edit[$key] ?? '') ?>" placeholder="<?= e($label) ?>">
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if ($hasAktif) : ?>
        <div class="field">
          <label class="check" style="padding-top:26px"><input type="checkbox" name="aktif" value="1" <?= (!$edit || !empty($edit['aktif'])) ? 'checked' : '' ?>> Aktif (dapat dipilih pada transaksi)</label>
        </div>
      <?php endif; ?>
    </div>
    <div class="flex mt">
      <button type="submit" class="btn btn-primary">✓ Simpan</button>
      <a class="btn btn-outline" href="index.php?page=<?= e($type) ?>">Batal</a>
    </div>
  </form>
</section>
<?php endif; ?>

<form class="filters" method="get" action="index.php">
  <input type="hidden" name="page" value="<?= e($type) ?>">
  <div class="field grow">
    <label for="q">Cari <?= e($cfg['singular']) ?></label>
    <input type="search" id="q" name="q" placeholder="Ketik kata kunci…" value="<?= e($q) ?>">
  </div>
  <button class="btn btn-primary" type="submit">Cari</button>
  <?php if ($q !== '') : ?><a class="btn btn-outline" href="index.php?page=<?= e($type) ?>">Reset</a><?php endif; ?>
</form>

<section class="card">
  <div class="flex" style="justify-content:space-between"><h3 style="margin:0"><?= e($cfg['plural']) ?></h3><span class="muted small"><?= number_format($total, 0, ',', '.') ?> data</span></div>
  <div class="table-wrap mt">
    <table>
      <thead><tr>
        <?php foreach ($cfg['cols'] as $c) : ?>
          <th><?= e($cfg['fields'][array_search($c, array_column($cfg['fields'], 0))][1] ?? ucfirst($c)) ?></th>
        <?php endforeach; ?>
        <?php if ($hasAktif) : ?><th class="center">Status</th><?php endif; ?>
        <?php if ($canWrite) : ?><th class="num">Aksi</th><?php endif; ?>
      </tr></thead>
      <tbody>
      <?php if (!$rows) : ?>
        <tr><td colspan="20"><div class="empty"><?= icon('tag') ?><p>Belum ada data<?= $q ? ' yang cocok dengan pencarian' : '' ?>.<br><?php if ($canWrite) : ?><a href="index.php?page=<?= e($type) ?>&action=create">Tambah data pertama →</a><?php endif; ?></p></div></td></tr>
      <?php endif; ?>
      <?php foreach ($rows as $r) : ?>
        <tr>
          <?php foreach ($cfg['cols'] as $c) : ?>
            <td><?= ($c === 'type' && isset($r[$c])) ? '<span class="badge badge-plain">' . e(ucfirst($r[$c])) . '</span>' : e($r[$c] ?? '-') ?></td>
          <?php endforeach; ?>
          <?php if ($hasAktif) : ?>
            <td class="center"><?= !empty($r['aktif']) ? '<span class="badge" style="--badge:#059669">Aktif</span>' : '<span class="badge" style="--badge:#94a3b8">Nonaktif</span>' ?></td>
          <?php endif; ?>
          <?php if ($canWrite) : ?>
            <td><div class="row-actions">
              <a class="btn btn-sm btn-outline" href="index.php?page=<?= e($type) ?>&action=edit&id=<?= (int)$r['id'] ?>">Ubah</a>
              <?php if ($hasAktif) : ?>
                <form method="post" action="index.php?page=<?= e($type) ?>" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline" type="submit"><?= !empty($r['aktif']) ? 'Nonaktifkan' : 'Aktifkan' ?></button></form>
              <?php endif; ?>
              <form method="post" action="index.php?page=<?= e($type) ?>" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-danger js-confirm" type="submit" data-confirm="Hapus <?= e($cfg['singular']) ?> ini? Tindakan ini tidak dapat dibatalkan.">Hapus</button></form>
            </div></td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pagination_links($pg, ['page' => $type] + ($q ? ['q' => $q] : [])) ?>
</section>
