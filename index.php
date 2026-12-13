<?php
declare(strict_types=1);

// Buffer output: halaman diproses (termasuk handler POST + redirect) setelah layout_top() dipanggil
// oleh router, jadi tanpa buffering header Location: akan gagal ("headers already sent").
ob_start();

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/app/db.php';
require_once __DIR__ . '/app/helpers.php';
require_once __DIR__ . '/app/auth.php';
require_once __DIR__ . '/app/stock.php';
require_once __DIR__ . '/app/layout.php';

start_session();

$page = get_str('page', '');
if ($page === '') {
    $page = current_user() ? 'dashboard' : 'login';
}

// Logout (POST + CSRF)
if ($page === 'logout') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        logout();
    }
    redirect('index.php?page=login');
}

// ===== Pemeriksaan database & instalasi =====
$dbError = null;
$notInstalled = false;
try {
    db()->query("SELECT 1 FROM users LIMIT 1");
} catch (Throwable $ex) {
    $dbError = $ex->getMessage();
    // Bedakan: server tidak terjangkau vs database ada tapi tabel belum dibuat
    $notInstalled = !str_contains(strtolower($dbError), 'unknown database') && !str_contains(strtolower($dbError), 'connection refused')
        && !str_contains(strtolower($dbError), '2002') && !str_contains(strtolower($dbError), '2003')
        && !str_contains(strtolower($dbError), 'access denied');
    if (str_contains(strtolower($dbError), 'doesn\'t exist') || str_contains(strtolower($dbError), 'unknown table') || str_contains(strtolower($dbError), 'unknown database')) {
        $notInstalled = true;
    }
}

if ($dbError !== null) {
    http_response_code(503);
    ?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Database Belum Siap — Inventori Pro</title>
<style>body{font-family:system-ui,Arial;background:#eef2f6;display:grid;place-items:center;min-height:100vh;margin:0;padding:20px}.c{background:#fff;border-radius:18px;padding:34px;max-width:600px;box-shadow:0 20px 50px -12px rgba(15,23,42,.25)}h1{margin:0 0 8px;font-size:21px}p,li{color:#475569;font-size:14px}code{background:#f1f5f9;padding:1px 6px;border-radius:5px}a.btn{display:inline-block;background:#0f766e;color:#fff;padding:11px 18px;border-radius:10px;text-decoration:none;font-weight:700;margin-top:12px}.err{background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:9px;padding:10px 12px;font-size:13px;word-break:break-word}</style></head>
<body><div class="c">
<h1>Database MySQL belum siap</h1>
<p>Inventori Pro membutuhkan database <b>MySQL</b>. Selesaikan langkah berikut lalu muat ulang halaman:</p>
<ol>
<li>Siapkan database MySQL (di XAMPP: aktifkan <b>MySQL</b>; di hosting: buat database lewat cPanel/phpMyAdmin).</li>
<li>Salin <code>.env.example</code> menjadi <code>.env</code>, lalu isi <code>DB_NAME</code>, <code>DB_USER</code>, <code>DB_PASS</code> sesuai server Anda.</li>
<li>Jalankan installer satu kali: buka <code>install.php</code> di browser, atau perintah <code>php install.php</code> di terminal.</li>
</ol>
<div class="err"><?= e($dbError) ?></div>
<a class="btn" href="install.php">Jalankan Installer →</a>
</div></body></html>
    <?php
    exit;
}
unset($notInstalled);

// Halaman login tidak perlu autentikasi
if ($page === 'login') {
    if (current_user()) {
        redirect('index.php?page=dashboard');
    }
    require __DIR__ . '/pages/login.php';
    exit;
}

require_login();

// ===== API JSON kecil (stok tersedia untuk form) =====
if ($page === 'api') {
    header('Content-Type: application/json; charset=UTF-8');
    $action = get_str('action');
    if ($action === 'stock') {
        $pid = (int)($_GET['product_id'] ?? 0);
        $wid = (int)($_GET['warehouse_id'] ?? 0);
        $st = db()->prepare("SELECT p.name, p.reorder_point, p.track_expiry, u.symbol FROM products p LEFT JOIN units u ON u.id=p.unit_id WHERE p.id=?");
        $st->execute([$pid]);
        $p = $st->fetch();
        if (!$p) {
            echo json_encode(['ok' => false]);
            exit;
        }
        $qty = stock_qty(db(), $pid, $wid);
        echo json_encode(['ok' => true, 'qty' => fmt_qty($qty), 'qty_num' => $qty, 'unit' => $p['symbol'] ?? '', 'reorder_point' => (float)$p['reorder_point'], 'track_expiry' => (bool)$p['track_expiry'], 'name' => $p['name']]);
        exit;
    }
    echo json_encode(['ok' => false, 'error' => 'aksi tidak dikenal']);
    exit;
}

// ===== Routing halaman =====
$routes = [
    'dashboard' => ['Dashboard', 'pages/dashboard.php'],
    'products'  => ['Produk', 'pages/products.php'],
    'categories'=> ['Kategori', 'pages/masters.php'],
    'units'     => ['Satuan', 'pages/masters.php'],
    'warehouses'=> ['Gudang / Lokasi', 'pages/masters.php'],
    'suppliers' => ['Supplier', 'pages/masters.php'],
    'customers' => ['Pelanggan / Departemen', 'pages/masters.php'],
    'stocks'    => ['Stok per Gudang', 'pages/stocks.php'],
    'stock_in'  => ['Barang Masuk', 'pages/stock_in.php'],
    'stock_out' => ['Barang Keluar', 'pages/stock_out.php'],
    'transfers' => ['Transfer Antar Gudang', 'pages/transfers.php'],
    'opname'    => ['Stock Opname', 'pages/opname.php'],
    'movements' => ['Kartu Stok & Mutasi', 'pages/movements.php'],
    'purchases' => ['Purchase Order', 'pages/purchases.php'],
    'reports'   => ['Laporan', 'pages/reports.php'],
    'labels'    => ['Label Barcode', 'pages/labels.php'],
    'users'     => ['Manajemen User', 'pages/users.php'],
    'audit'     => ['Audit Log', 'pages/audit.php'],
    'settings'  => ['Pengaturan Perusahaan', 'pages/settings.php'],
    'profile'   => ['Profil Saya', 'pages/profile.php'],
];

if (!isset($routes[$page])) {
    http_response_code(404);
    $page = 'dashboard';
}

[$title, $file] = $routes[$page];

// Mode cetak (PO & label): halaman merender HTML sendiri tanpa layout
if (isset($_GET['print'])) {
    require __DIR__ . '/' . $file;
    exit;
}

try {
    layout_top($title, $page);
    require __DIR__ . '/' . $file;
    layout_bottom();
} catch (Throwable $ex) {
    if (APP_DEBUG) {
        echo '<div class="card"><div class="alert alert-error"><strong>Error (' . e($ex->getMessage()) . ')</strong><pre style="white-space:pre-wrap">' . e($ex->getTraceAsString()) . '</pre></div></div>';
        layout_bottom();
    } else {
        error_log('[InventoriPro] ' . $ex->getMessage());
        echo '<div class="card"><div class="alert alert-error">Terjadi kesalahan internal. Bila berlanjut, hubungi administrator dan sebutkan waktu kejadian. Detail error tercatat di log server.</div></div>';
        layout_bottom();
    }
}
