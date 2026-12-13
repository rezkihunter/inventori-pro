<?php
/**
 * Installer Inventori Pro (MySQL)
 * Web : buka install.php SEKALI setelah .env dibuat & MySQL aktif.
 * CLI : php install.php
 * Aman: bila database sudah berisi user, installer versi web menolak berjalan lagi.
 */
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/app/db.php';
require_once __DIR__ . '/app/schema.php';

$isCli = (PHP_SAPI === 'cli');

function out_line(string $s, bool $isCli): void
{
    if ($isCli) {
        fwrite(STDOUT, $s . PHP_EOL);
    } else {
        echo '<div class="ins-line">' . htmlspecialchars($s, ENT_QUOTES, 'UTF-8') . '</div>';
    }
}

if (!preg_match('/^[A-Za-z0-9_]+$/', DB_NAME)) {
    $msg = 'Nama database tidak valid: ' . DB_NAME . ' (hanya huruf, angka, garis bawah).';
    if ($isCli) { fwrite(STDERR, $msg . PHP_EOL); exit(1); }
    http_response_code(500);
    echo '<pre>' . htmlspecialchars($msg) . '</pre>';
    exit;
}

$alreadyInstalled = false;
try {
    $probe = db();
    $alreadyInstalled = (int)$probe->query("SELECT COUNT(*) FROM users")->fetchColumn() > 0;
} catch (Throwable) {
    $alreadyInstalled = false; // database/tabel belum ada — lanjut instalasi
}

if ($alreadyInstalled && !$isCli) {
    http_response_code(403);
    ?>
    <!doctype html><html lang="id"><head><meta charset="utf-8"><title>Sudah Terpasang — Inventori Pro</title>
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <style>body{font-family:system-ui,Arial;background:#eef2f6;display:grid;place-items:center;min-height:100vh;margin:0;padding:20px}.c{background:#fff;border-radius:16px;padding:32px;max-width:520px;box-shadow:0 20px 50px -12px rgba(15,23,42,.25);text-align:center}h1{margin:0 0 8px;font-size:21px}p{color:#64748b}a{display:inline-block;background:#0f766e;color:#fff;padding:10px 18px;border-radius:10px;text-decoration:none;font-weight:700;margin-top:10px}</style></head>
    <body><div class="c"><h1>✓ Aplikasi sudah terpasang</h1><p>Database <b><?= htmlspecialchars(DB_NAME) ?></b> sudah berisi data pengguna. Demi keamanan, installer web dinonaktifkan.</p><p class="small">Bila Anda memang ingin memasang ulang dari nol, kosongkan/hapus database tersebut di phpMyAdmin / MySQL, lalu buka kembali halaman ini.</p><a href="index.php">Masuk ke Aplikasi</a></div></body></html>
    <?php
    exit;
}

if ($isCli) {
    out_line('=== Installer Inventori Pro (MySQL) ===', true);
    out_line('Host: ' . DB_HOST . ':' . DB_PORT . '  Database: ' . DB_NAME . '  User: ' . DB_USER, true);
}

$buffer = [];
try {
    try {
        $server = db_connect_server();
        $server->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $buffer[] = 'Database "' . DB_NAME . '" siap.';
    } catch (Throwable $createEx) {
        // Di banyak hosting/Docker, database sudah dibuat admin (cPanel/MySQL entrypoint)
        // dan user aplikasi tidak punya hak CREATE DATABASE global — lanjutkan bila
        // database tersebut memang dapat diakses oleh user aplikasi.
        try {
            db()->query("SELECT 1");
            $buffer[] = 'Database "' . DB_NAME . '" sudah ada dan dapat diakses (dibuat oleh admin/hosting).';
        } catch (Throwable) {
            throw $createEx;
        }
    }
    $pdo = db();
    run_schema($pdo);
    $buffer[] = 'Tabel aplikasi dibuat (users, products, stocks, purchase_orders, transfers, opname, audit, dst).';
    $seeded = seed_if_empty($pdo);
    $buffer[] = $seeded ? 'Data awal contoh dimuat (kategori, satuan, 2 gudang, supplier, 16 produk, stok awal, 1 PO).' : 'Data awal tidak dimuat karena database sudah berisi pengguna.';
} catch (Throwable $ex) {
    $msg = 'GAGAL instalasi: ' . $ex->getMessage();
    if ($isCli) {
        fwrite(STDERR, $msg . PHP_EOL);
        fwrite(STDERR, 'Periksa .env (DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASS) dan pastikan server MySQL aktif serta user memiliki hak CREATE DATABASE/ALL PRIVILEGES pada database aplikasi.' . PHP_EOL);
        exit(1);
    }
    http_response_code(500);
    echo '<pre style="font-family:system-ui;background:#fef2f2;color:#991b1b;padding:16px;border-radius:10px;max-width:640px;margin:40px auto;white-space:pre-wrap">' . htmlspecialchars($msg) . "\nPeriksa .env dan pastikan MySQL aktif (XAMPP: Start MySQL; hosting: buat database MySQL lalu sesuaikan .env).</pre>";
    exit;
}

$accounts = [
    'admin / admin123 — Administrator (akses penuh) — GANTI PASSWORD setelah login pertama!',
    'manager / manager123 — Manajer Gudang',
    'operator / operator123 — Operator Gudang',
    'viewer / viewer123 — Viewer (hanya lihat)',
];

if ($isCli) {
    foreach ($buffer as $b) out_line('[OK] ' . $b, true);
    out_line('', true);
    out_line('Akun awal:', true);
    foreach ($accounts as $a) out_line('  - ' . $a, true);
    out_line('', true);
    out_line('Jalankan server lokal:  php -S localhost:8000', true);
    out_line('Lalu buka:              http://localhost:8000', true);
    exit(0);
}
?>
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Instalasi Berhasil — Inventori Pro</title>
<style>
body{font-family:system-ui,-apple-system,"Segoe UI",Arial;background:#eef2f6;display:grid;place-items:center;min-height:100vh;margin:0;padding:20px}
.c{background:#fff;border-radius:18px;padding:34px;max-width:560px;width:100%;box-shadow:0 20px 50px -12px rgba(15,23,42,.25)}
h1{margin:0 0 6px;font-size:22px}.sub{color:#64748b;margin:0 0 18px}
.ins-line{background:#f0fdfa;border:1px solid #a7f3d0;color:#065f46;border-radius:9px;padding:9px 12px;margin-bottom:8px;font-size:13.5px}
.acc{background:#fffbeb;border:1px solid #fde68a;border-radius:10px;padding:12px 14px;font-size:13.5px;margin:6px 0}
.acc code{font-weight:700;background:#fff;border:1px solid #fde68a;border-radius:5px;padding:0 5px}
a.btn{display:inline-block;background:#0f766e;color:#fff;padding:12px 20px;border-radius:11px;text-decoration:none;font-weight:700;margin-top:12px}
.warn{color:#92400e;font-size:13px}
</style></head>
<body><div class="c">
<h1>✓ Instalasi Berhasil</h1>
<p class="sub">Inventori Pro terpasang pada database MySQL <b><?= htmlspecialchars(DB_NAME) ?></b>.</p>
<?php foreach ($buffer as $b) out_line('[OK] ' . $b, false); ?>
<p style="margin:16px 0 4px;font-weight:700">Akun awal (data contoh):</p>
<?php foreach ($accounts as $a) echo '<div class="acc"><code>' . htmlspecialchars(explode(' —', $a)[0]) . '</code>' . htmlspecialchars(substr($a, strpos($a, ' —'))) . '</div>'; ?>
<p class="warn">⚠ Segera ganti password akun <code>admin</code> dari menu Profil setelah login pertama, bila ini dipasang untuk perusahaan sungguhan. Hapus data contoh melalui database bila tidak diperlukan.</p>
<a class="btn" href="index.php">Masuk ke Aplikasi →</a>
</div></body></html>
