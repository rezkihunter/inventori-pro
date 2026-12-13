<?php
declare(strict_types=1);
$pdo = db();
$canWrite = can(['admin', 'manager', 'operator']);

// ---------- Template impor CSV ----------
if (get_str('template') === '1') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="template-impor-produk.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['sku', 'barcode', 'nama', 'kategori', 'satuan_simbol', 'harga_beli', 'harga_jual', 'stok_min', 'titik_pesan_ulang', 'stok_maks'], ';');
    fputcsv($out, ['BRG-100', '8990001000100', 'Contoh Produk Baru', 'Elektronik', 'pcs', 100000, 150000, 10, 20, 500], ';');
    fclose($out);
    exit;
}

// ---------- Ekspor CSV ----------
$qExport = get_str('q');
$catExport = (int)($_GET['kategori'] ?? 0);
if (get_str('export') === '1') {
    $sql = "SELECT p.sku,p.barcode,p.name,c.name AS kategori,u.symbol AS satuan,p.buy_price,p.sell_price,p.min_stock,p.reorder_point,p.max_stock,
                   COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.product_id=p.id),0) AS total_stok, p.aktif
            FROM products p LEFT JOIN categories c ON c.id=p.category_id LEFT JOIN units u ON u.id=p.unit_id WHERE 1=1";
    $params = [];
    if ($qExport !== '') { $sql .= " AND (p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)"; $params = array_merge($params, ['%' . $qExport . '%', '%' . $qExport . '%', '%' . $qExport . '%']); }
    if ($catExport > 0) { $sql .= " AND p.category_id=?"; $params[] = $catExport; }
    $sql .= " ORDER BY p.name ASC";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $rows[] = [$r['sku'], $r['barcode'] ?? '', $r['name'], $r['kategori'] ?? '', $r['satuan'] ?? '', $r['buy_price'], $r['sell_price'], $r['min_stock'], $r['reorder_point'], $r['max_stock'], $r['total_stok'], !empty($r['aktif']) ? 'Aktif' : 'Nonaktif'];
    }
    export_csv('produk-' . date('Ymd-His') . '.csv', ['SKU', 'Barcode', 'Nama Produk', 'Kategori', 'Satuan', 'Harga Beli', 'Harga Jual', 'Stok Min', 'Titik Pesan Ulang', 'Stok Maks', 'Total Stok', 'Status'], $rows);
}

// ---------- Aksi POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    require_can(['admin', 'manager', 'operator']);
    $action = post_str('action');

    if ($action === 'delete') {
        $id = post_int('id');
        $st = $pdo->prepare("SELECT COUNT(*) FROM stock_movements WHERE product_id=?");
        $st->execute([$id]);
        if ((int)$st->fetchColumn() > 0) {
            flash('error', 'Produk ini sudah memiliki riwayat mutasi stok dan tidak dapat dihapus. Nonaktifkan produk bila sudah tidak dipakai.');
            back('index.php?page=products');
        }
        $pdo->prepare("DELETE FROM products WHERE id=?")->execute([$id]);
        audit('delete_product', 'products', (string)$id);
        flash('success', 'Produk berhasil dihapus.');
        redirect('index.php?page=products');
    }

    if ($action === 'toggle') {
        $id = post_int('id');
        $pdo->prepare("UPDATE products SET aktif = 1 - aktif WHERE id=?")->execute([$id]);
        audit('toggle_product', 'products', (string)$id);
        back('index.php?page=products');
    }

    if ($action === 'import') {
        $file = $_FILES['csv'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            flash('error', 'Pilih file CSV terlebih dahulu.');
            back('index.php?page=products&action=import');
        }
        $fh = fopen($file['tmp_name'], 'r');
        $first = fgets($fh);
        if ($first === false) {
            flash('error', 'File CSV kosong.');
            back('index.php?page=products&action=import');
        }
        $delim = str_contains($first, ';') ? ';' : ',';
        $header = array_map(fn($h) => strtolower(trim($h)), str_getcsv(rtrim($first, "\r\n"), $delim));
        $idx = array_flip($header);
        $need = ['sku', 'nama'];
        foreach ($need as $n) {
            if (!isset($idx[$n])) {
                fclose($fh);
                flash('error', 'Kolom wajib ' . $n . ' tidak ditemukan pada file. Gunakan template yang disediakan.');
                back('index.php?page=products&action=import');
            }
        }
        $getCat = function (string $name) use ($pdo): ?int {
            if ($name === '') return null;
            $st = $pdo->prepare("SELECT id FROM categories WHERE name=?");
            $st->execute([$name]);
            $id = $st->fetchColumn();
            if ($id) return (int)$id;
            $pdo->prepare("INSERT INTO categories (name) VALUES (?)")->execute([$name]);
            return (int)$pdo->lastInsertId();
        };
        $getUnit = function (string $sym) use ($pdo): ?int {
            if ($sym === '') return null;
            $st = $pdo->prepare("SELECT id FROM units WHERE symbol=?");
            $st->execute([$sym]);
            $id = $st->fetchColumn();
            if ($id) return (int)$id;
            $pdo->prepare("INSERT INTO units (name,symbol) VALUES (?,?)")->execute([$sym, $sym]);
            return (int)$pdo->lastInsertId();
        };
        $ok = 0; $skip = 0; $errors = [];
        $ins = $pdo->prepare("INSERT INTO products (sku,barcode,name,category_id,unit_id,buy_price,sell_price,min_stock,reorder_point,max_stock) VALUES (?,?,?,?,?,?,?,?,?,?)");
        $lineNo = 1;
        while (($row = fgetcsv($fh, 0, $delim)) !== false) {
            $lineNo++;
            if (count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) continue;
            $cell = fn($k) => isset($idx[$k]) && isset($row[$idx[$k]]) ? trim((string)$row[$idx[$k]]) : '';
            $sku = $cell('sku'); $nama = $cell('nama');
            if ($sku === '' || $nama === '') { $skip++; $errors[] = "Baris $lineNo: sku/nama kosong"; continue; }
            $st = $pdo->prepare("SELECT COUNT(*) FROM products WHERE sku=?");
            $st->execute([$sku]);
            if ((int)$st->fetchColumn() > 0) { $skip++; $errors[] = "Baris $lineNo: SKU $sku sudah ada"; continue; }
            $num = function (string $v): float { $v = str_replace(['Rp', ' '], '', $v); return is_numeric(str_replace(',', '.', $v)) ? (float)str_replace(',', '.', $v) : 0; };
            try {
                $ins->execute([$sku, $cell('barcode') ?: null, $nama, $getCat($cell('kategori')), $getUnit($cell('satuan_simbol') ?: $cell('satuan') ?: 'pcs'),
                    $num($cell('harga_beli')), $num($cell('harga_jual')), $num($cell('stok_min')), $num($cell('titik_pesan_ulang')), $num($cell('stok_maks'))]);
                $ok++;
            } catch (Throwable $ex) {
                $skip++; $errors[] = "Baris $lineNo: " . $ex->getMessage();
            }
        }
        fclose($fh);
        audit('import_products', 'products', '', "Impor CSV: $ok berhasil, $skip dilewati");
        $msg = "Impor selesai: <strong>$ok produk baru</strong>" . ($skip ? ", $skip dilewati. " . e(implode('; ', array_slice($errors, 0, 5))) : '.');
        flash($ok ? 'success' : 'error', $msg);
        redirect('index.php?page=products');
    }

    if ($action === 'save') {
        $id = post_int('id');
        $sku = post_str('sku'); $name = post_str('name');
        if ($sku === '' || $name === '') {
            flash('error', 'SKU dan Nama Produk wajib diisi.');
            back('index.php?page=products');
        }
        // Foto produk (opsional)
        $image = post_str('existing_image');
        $upload = $_FILES['image'] ?? null;
        if ($upload && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'webp'];
            $finfo = mime_content_type($upload['tmp_name']);
            $okMime = in_array($finfo, ['image/jpeg', 'image/png', 'image/webp'], true);
            if (!in_array($ext, $allowed, true) || !$okMime || $upload['size'] > 2 * 1024 * 1024) {
                flash('error', 'Foto produk tidak valid (hanya JPG/PNG/WebP maks. 2 MB).');
                back('index.php?page=products');
            }
            $dir = __DIR__ . '/../uploads/products';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $fname = 'prod-' . ($id > 0 ? $id : 'baru') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (move_uploaded_file($upload['tmp_name'], $dir . '/' . $fname)) {
                if ($image !== '' && is_file($dir . '/' . basename($image))) unlink($dir . '/' . basename($image));
                $image = $fname;
            }
        }
        $data = [$sku, post_str('barcode') ?: null, $name, post_int('category_id') ?: null, post_int('unit_id') ?: null,
            post_str('description') ?: null, post_float('buy_price'), post_float('sell_price'),
            post_float('min_stock'), post_float('reorder_point'), post_float('max_stock'),
            isset($_POST['track_batch']) ? 1 : 0, isset($_POST['track_expiry']) ? 1 : 0,
            post_int('default_warehouse_id') ?: null, $image ?: null, isset($_POST['aktif']) ? 1 : 0];
        try {
            if ($id > 0) {
                $pdo->prepare("UPDATE products SET sku=?,barcode=?,name=?,category_id=?,unit_id=?,description=?,buy_price=?,sell_price=?,min_stock=?,reorder_point=?,max_stock=?,track_batch=?,track_expiry=?,default_warehouse_id=?,image=?,aktif=? WHERE id=?")
                    ->execute([...$data, $id]);
                audit('update_product', 'products', (string)$id, $sku . ' - ' . $name);
                flash('success', 'Produk <strong>' . e($name) . '</strong> berhasil diperbarui.');
            } else {
                $pdo->prepare("INSERT INTO products (sku,barcode,name,category_id,unit_id,description,buy_price,sell_price,min_stock,reorder_point,max_stock,track_batch,track_expiry,default_warehouse_id,image,aktif) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
                    ->execute($data);
                $id = (int)$pdo->lastInsertId();
                audit('create_product', 'products', (string)$id, $sku . ' - ' . $name);
                flash('success', 'Produk <strong>' . e($name) . '</strong> berhasil ditambahkan. Catat stok awalnya melalui menu <a href="index.php?page=stock_in">Barang Masuk</a>.');
            }
        } catch (Throwable $ex) {
            flash('error', 'Gagal menyimpan produk. SKU kemungkinan sudah digunakan produk lain.');
            back('index.php?page=products');
        }
        redirect('index.php?page=products');
    }
    redirect('index.php?page=products');
}

// ---------- Form ----------
$actionGet = get_str('action');
$edit = null;
if ($actionGet === 'edit') {
    $st = $pdo->prepare("SELECT * FROM products WHERE id=?");
    $st->execute([(int)($_GET['id'] ?? 0)]);
    $edit = $st->fetch() ?: null;
}
$showForm = $canWrite && in_array($actionGet, ['create', 'edit'], true);
$showImport = $canWrite && $actionGet === 'import';

$categories = $pdo->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll();
$units = $pdo->query("SELECT * FROM units ORDER BY name ASC")->fetchAll();
$warehouses = $pdo->query("SELECT * FROM warehouses WHERE aktif=1 ORDER BY name ASC")->fetchAll();

// ---------- Daftar ----------
$q = get_str('q');
$catId = (int)($_GET['kategori'] ?? 0);
$status = get_str('status', 'aktif');
$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)';
    $params = array_merge($params, ['%' . $q . '%', '%' . $q . '%', '%' . $q . '%']);
}
if ($catId > 0) { $where[] = 'p.category_id=?'; $params[] = $catId; }
if ($status === 'aktif') $where[] = 'p.aktif=1';
if ($status === 'nonaktif') $where[] = 'p.aktif=0';
$whereSql = implode(' AND ', $where);

$st = $pdo->prepare("SELECT COUNT(*) FROM products p WHERE $whereSql");
$st->execute($params);
$total = (int)$st->fetchColumn();
$pg = paginate($total, 15);
$st = $pdo->prepare("SELECT p.*, c.name AS cat_name, u.symbol AS unit_symbol, u.name AS unit_name,
                            COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.product_id=p.id),0) AS total_qty
                     FROM products p LEFT JOIN categories c ON c.id=p.category_id LEFT JOIN units u ON u.id=p.unit_id
                     WHERE $whereSql ORDER BY p.name ASC LIMIT ? OFFSET ?");
$st->execute([...$params, $pg['per'], $pg['offset']]);
$rows = $st->fetchAll();
// Stok per gudang untuk baris yang tampil
$whList = $pdo->query("SELECT id,code FROM warehouses ORDER BY name ASC")->fetchAll();
$stockMap = [];
if ($rows) {
    $ids = implode(',', array_map(fn($r) => (int)$r['id'], $rows));
    foreach ($pdo->query("SELECT product_id,warehouse_id,qty FROM stocks WHERE product_id IN ($ids)") as $s) {
        $stockMap[$s['product_id']][$s['warehouse_id']] = (float)$s['qty'];
    }
}

$actions = '';
if ($canWrite) {
    $actions .= '<a class="btn btn-outline" href="index.php?page=products&action=import">⇪ Impor CSV</a>';
    $actions .= '<a class="btn btn-outline" href="index.php?page=products&export=1' . ($q ? '&q=' . e(urlencode($q)) : '') . ($catId ? '&kategori=' . $catId : '') . '">⇩ Ekspor CSV</a>';
    $actions .= '<a class="btn btn-primary" href="index.php?page=products&action=create">+ Produk Baru</a>';
} else {
    $actions .= '<a class="btn btn-outline" href="index.php?page=products&export=1">⇩ Ekspor CSV</a>';
}
page_head('Produk', 'Katalog produk dengan SKU, barcode, harga beli/jual, batas stok minimum & titik pesan ulang, serta pelacakan batch/kedaluwarsa.', $actions);
?>

<?php if ($showImport) : ?>
<section class="card">
  <h3>Impor Produk dari CSV</h3>
  <p class="card-sub">Pemisah titik koma (;) atau koma (,). Kolom wajib: <code>sku</code> dan <code>nama</code>. Kategori &amp; satuan yang belum ada akan dibuat otomatis. SKU yang sudah ada dilewati (tidak ditimpa).</p>
  <form method="post" enctype="multipart/form-data" action="index.php?page=products">
    <?= csrf_field() ?><input type="hidden" name="action" value="import">
    <div class="form-grid">
      <div class="field span2"><label for="csv">File CSV <span class="req">*</span></label><input type="file" id="csv" name="csv" accept=".csv,text/csv" required></div>
    </div>
    <div class="flex mt">
      <button class="btn btn-primary" type="submit">⇪ Impor Sekarang</button>
      <a class="btn btn-outline" href="index.php?page=products&template=1">Unduh Template CSV</a>
      <a class="btn btn-outline" href="index.php?page=products">Batal</a>
    </div>
  </form>
</section>
<?php endif; ?>

<?php if ($showForm) : ?>
<section class="card">
  <h3><?= $edit ? 'Ubah Produk' : 'Tambah Produk Baru' ?></h3>
  <p class="card-sub">SKU harus unik. Harga &amp; batas stok dipakai untuk laporan nilai persediaan dan peringatan stok menipis.</p>
  <form method="post" enctype="multipart/form-data" action="index.php?page=products">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <input type="hidden" name="existing_image" value="<?= e($edit['image'] ?? '') ?>">
    <div class="form-grid">
      <div class="field"><label for="sku">SKU <span class="req">*</span></label><input type="text" id="sku" name="sku" required value="<?= e($edit['sku'] ?? '') ?>" placeholder="BRG-100"><div class="help">Kode unik internal perusahaan.</div></div>
      <div class="field"><label for="barcode">Barcode</label><input type="text" id="barcode" name="barcode" value="<?= e($edit['barcode'] ?? '') ?>" placeholder="8990001…"></div>
      <div class="field span2"><label for="name">Nama Produk <span class="req">*</span></label><input type="text" id="name" name="name" required value="<?= e($edit['name'] ?? '') ?>" placeholder="Nama produk lengkap"></div>
      <div class="field"><label for="category_id">Kategori</label>
        <select id="category_id" name="category_id"><option value="">— Tanpa kategori —</option>
        <?php foreach ($categories as $c) : ?><option value="<?= (int)$c['id'] ?>"<?= ((int)($edit['category_id'] ?? 0) === (int)$c['id']) ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label for="unit_id">Satuan</label>
        <select id="unit_id" name="unit_id"><option value="">— Pilih satuan —</option>
        <?php foreach ($units as $u) : ?><option value="<?= (int)$u['id'] ?>"<?= ((int)($edit['unit_id'] ?? 0) === (int)$u['id']) ? ' selected' : '' ?>><?= e($u['name'] . ' (' . $u['symbol'] . ')') ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label for="buy_price">Harga Beli (Rp)</label><input type="number" id="buy_price" name="buy_price" min="0" step="any" value="<?= e($edit['buy_price'] ?? '0') ?>"></div>
      <div class="field"><label for="sell_price">Harga Jual (Rp)</label><input type="number" id="sell_price" name="sell_price" min="0" step="any" value="<?= e($edit['sell_price'] ?? '0') ?>"></div>
      <div class="field"><label for="min_stock">Stok Minimum</label><input type="number" id="min_stock" name="min_stock" min="0" step="any" value="<?= e($edit['min_stock'] ?? '0') ?>"><div class="help">Di bawah ini dianggap stok rendah.</div></div>
      <div class="field"><label for="reorder_point">Titik Pesan Ulang</label><input type="number" id="reorder_point" name="reorder_point" min="0" step="any" value="<?= e($edit['reorder_point'] ?? '0') ?>"><div class="help">Muncul di daftar peringatan bila stok total ≤ nilai ini.</div></div>
      <div class="field"><label for="max_stock">Stok Maksimum</label><input type="number" id="max_stock" name="max_stock" min="0" step="any" value="<?= e($edit['max_stock'] ?? '0') ?>"></div>
      <div class="field"><label for="default_warehouse_id">Gudang Utama Produk</label>
        <select id="default_warehouse_id" name="default_warehouse_id"><option value="">— Otomatis (terserah) —</option>
        <?php foreach ($warehouses as $w) : ?><option value="<?= (int)$w['id'] ?>"<?= ((int)($edit['default_warehouse_id'] ?? 0) === (int)$w['id']) ? ' selected' : '' ?>><?= e($w['code'] . ' — ' . $w['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field span2"><label for="description">Keterangan</label><textarea id="description" name="description" placeholder="Spesifikasi, catatan penyimpanan, dsb. (opsional)"><?= e($edit['description'] ?? '') ?></textarea></div>
      <div class="field"><label for="image">Foto Produk (JPG/PNG/WebP, maks 2 MB)</label><input type="file" id="image" name="image" accept=".jpg,.jpeg,.png,.webp">
        <?php if (!empty($edit['image'])) : ?><div class="help">Foto saat ini: <?= e($edit['image']) ?> (unggah baru untuk mengganti)</div><?php endif; ?></div>
      <div class="field">
        <label>Opsi</label>
        <label class="check"><input type="checkbox" name="track_batch" value="1" <?= !empty($edit['track_batch']) ? 'checked' : '' ?>> Lacak nomor batch</label>
        <label class="check"><input type="checkbox" name="track_expiry" value="1" <?= !empty($edit['track_expiry']) ? 'checked' : '' ?>> Lacak tanggal kedaluwarsa</label>
        <label class="check"><input type="checkbox" name="aktif" value="1" <?= (!$edit || !empty($edit['aktif'])) ? 'checked' : '' ?>> Produk aktif</label>
      </div>
    </div>
    <div class="flex mt">
      <button type="submit" class="btn btn-primary">✓ Simpan Produk</button>
      <a class="btn btn-outline" href="index.php?page=products">Batal</a>
    </div>
  </form>
</section>
<?php endif; ?>

<form class="filters" method="get" action="index.php">
  <input type="hidden" name="page" value="products">
  <div class="field grow"><label for="q">Cari nama / SKU / barcode</label><input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="misal: kertas, BRG-003, 8990…"></div>
  <div class="field"><label for="kategori">Kategori</label>
    <select id="kategori" name="kategori"><option value="0">Semua kategori</option>
    <?php foreach ($categories as $c) : ?><option value="<?= (int)$c['id'] ?>"<?= $catId === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
    </select></div>
  <div class="field"><label for="status">Status</label>
    <select id="status" name="status">
      <option value="aktif"<?= $status === 'aktif' ? ' selected' : '' ?>>Aktif saja</option>
      <option value="nonaktif"<?= $status === 'nonaktif' ? ' selected' : '' ?>>Nonaktif</option>
      <option value="semua"<?= $status === 'semua' ? ' selected' : '' ?>>Semua</option>
    </select></div>
  <button class="btn btn-primary" type="submit">Tampilkan</button>
  <?php if ($q || $catId || $status !== 'aktif') : ?><a class="btn btn-outline" href="index.php?page=products">Reset</a><?php endif; ?>
</form>

<section class="card">
  <div class="flex" style="justify-content:space-between"><h3 style="margin:0">Daftar Produk</h3><span class="muted small"><?= number_format($total, 0, ',', '.') ?> produk</span></div>
  <div class="table-wrap mt">
    <table>
      <thead><tr><th>Produk</th><th>Kategori</th><th class="num">Total Stok</th><th>Stok per Gudang</th><th class="num">Harga Beli / Jual</th><th class="center">Status Stok</th><th class="num">Aksi</th></tr></thead>
      <tbody>
      <?php if (!$rows) : ?>
        <tr><td colspan="7"><div class="empty"><?= icon('box') ?><p>Belum ada produk<?= $q ? ' yang cocok' : '' ?>.<br><?php if ($canWrite) : ?><a href="index.php?page=products&action=create">Tambah produk pertama →</a> · <a href="index.php?page=products&action=import">Impor dari CSV</a><?php endif; ?></p></div></td></tr>
      <?php endif; ?>
      <?php foreach ($rows as $r) : ?>
        <?php
        $tq = (float)$r['total_qty'];
        $stokBadge = !empty($r['aktif']) === false ? '<span class="badge" style="--badge:#94a3b8">Nonaktif</span>'
            : ($tq <= 0 ? '<span class="badge" style="--badge:#dc2626">Kosong</span>'
            : ((float)$r['reorder_point'] > 0 && $tq <= (float)$r['reorder_point'] ? '<span class="badge" style="--badge:#d97706">Menipis</span>'
            : ((float)$r['min_stock'] > 0 && $tq <= (float)$r['min_stock'] ? '<span class="badge" style="--badge:#d97706">Rendah</span>'
            : '<span class="badge" style="--badge:#059669">Aman</span>')));
        $initials = strtoupper(implode('', array_map(fn($w) => $w[0] ?? '', array_slice(explode(' ', $r['name']), 0, 2))));
        ?>
        <tr>
          <td><div class="prod-cell">
            <span class="prod-thumb"><?php if (!empty($r['image']) && is_file(__DIR__ . '/../uploads/products/' . basename($r['image']))) : ?><img src="uploads/products/<?= e(basename($r['image'])) ?>" alt="Foto <?= e($r['name']) ?>"><?php else : ?><?= e($initials) ?><?php endif; ?></span>
            <span><strong><?= e($r['name']) ?></strong><br><small class="muted"><?= e($r['sku']) ?><?= $r['barcode'] ? ' · ' . e($r['barcode']) : '' ?></small>
            <?php if (!empty($r['track_batch']) || !empty($r['track_expiry'])) : ?><br><small class="muted"><?= !empty($r['track_batch']) ? 'Batch' : '' ?><?= !empty($r['track_batch']) && !empty($r['track_expiry']) ? ' + ' : '' ?><?= !empty($r['track_expiry']) ? 'Kedaluwarsa' : '' ?></small><?php endif; ?></span>
          </div></td>
          <td><?= e($r['cat_name'] ?? '-') ?></td>
          <td class="num"><strong><?= fmt_qty($tq) ?></strong> <span class="muted"><?= e($r['unit_symbol'] ?? '') ?></span><br><small class="muted">min <?= fmt_qty((float)$r['min_stock']) ?> · pesan <?= fmt_qty((float)$r['reorder_point']) ?></small></td>
          <td class="small"><?php $hasAny = false; foreach ($whList as $w) : $qv = $stockMap[$r['id']][$w['id']] ?? 0; if ($qv != 0) { $hasAny = true; echo e($w['code']) . ': ' . fmt_qty((float)$qv) . '<br>'; } endforeach; ?><?= $hasAny ? '' : '<span class="muted">—</span>' ?></td>
          <td class="num"><?= e(rp((float)$r['buy_price'])) ?><br><small class="muted">Jual <?= e(rp((float)$r['sell_price'])) ?></small></td>
          <td class="center"><?= $stokBadge ?></td>
          <td><div class="row-actions">
            <a class="btn btn-sm btn-outline" title="Kartu stok produk ini" href="index.php?page=movements&product_id=<?= (int)$r['id'] ?>">Kartu Stok</a>
            <a class="btn btn-sm btn-outline" title="Cetak label barcode" href="index.php?page=labels&ids[]=<?= (int)$r['id'] ?>">Label</a>
            <?php if ($canWrite) : ?>
              <a class="btn btn-sm btn-outline" href="index.php?page=products&action=edit&id=<?= (int)$r['id'] ?>">Ubah</a>
              <form method="post" action="index.php?page=products" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline" type="submit"><?= !empty($r['aktif']) ? 'Nonaktifkan' : 'Aktifkan' ?></button></form>
              <form method="post" action="index.php?page=products" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-danger js-confirm" type="submit" data-confirm="Hapus produk ini? Produk yang sudah punya mutasi stok tidak bisa dihapus (gunakan Nonaktifkan).">Hapus</button></form>
            <?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pagination_links($pg, array_filter(['page' => 'products', 'q' => $q, 'kategori' => $catId ?: null, 'status' => $status === 'aktif' ? null : $status])) ?>
</section>
