<?php
declare(strict_types=1);

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = post_str('username');
    $password = (string)($_POST['password'] ?? '');
    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } elseif (attempt_login($username, $password)) {
        flash('success', 'Selamat datang kembali, ' . e(current_user()['name'] ?? '') . '.');
        redirect('index.php?page=dashboard');
    } else {
        $error = 'Username atau password salah. Silakan coba lagi.';
        // Audit percobaan gagal (tanpa menyimpan password)
        try {
            db()->prepare("INSERT INTO audit_logs (username,action,entity,detail,ip_address) VALUES (?,?,?,?,?)")
                ->execute([$username, 'login_failed', 'user', 'Percobaan login gagal untuk username: ' . $username, $_SERVER['REMOTE_ADDR'] ?? null]);
        } catch (Throwable) {
        }
    }
}
$company = setting('company_name', APP_NAME);
$tagline = setting('company_tagline', 'Sistem Manajemen Inventori & Gudang');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk — <?= e($company) ?></title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%230f766e'/%3E%3Cpath d='M8 22V12h4v10H8zm6 0V8h4v14h-4zm6 0v-7h4v7h-4z' fill='white'/%3E%3C/svg%3E">
<link rel="stylesheet" href="assets/css/style.css?v=2">
</head>
<body class="login-body">
<div class="login-wrap">
  <section class="login-hero">
    <div class="login-mark">▥</div>
    <h1>Kelola stok gudang dengan akurat, cepat, dan tanpa ribet.</h1>
    <p><?= e($tagline) ?> — dari pembelian ke supplier, barang masuk/keluar, transfer antar gudang, sampai stock opname dan laporan nilai persediaan, semua tercatat otomatis dalam satu sistem.</p>
    <div class="login-feats">
      <div><i>✓</i> Multi-gudang, multi-batch &amp; peringatan kedaluwarsa</div>
      <div><i>✓</i> Kartu stok &amp; audit trail setiap pergerakan barang</div>
      <div><i>✓</i> Peringatan stok menipis berbasis titik pesan ulang</div>
      <div><i>✓</i> Laporan siap ekspor untuk managemen &amp; akuntansi</div>
    </div>
  </section>

  <section class="login-form">
    <h2>Selamat datang kembali</h2>
    <p class="sub">Masuk dengan akun perusahaan Anda untuk melanjutkan.</p>

    <?php if ($error !== '') : ?>
      <div class="alert alert-error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="index.php?page=login" autocomplete="on">
      <?= csrf_field() ?>
      <div class="field">
        <label for="username">Username <span class="req">*</span></label>
        <input type="text" id="username" name="username" required autofocus autocomplete="username" placeholder="misal: admin" value="<?= e(get_str('u')) ?>">
      </div>
      <div class="field">
        <label for="password">Password <span class="req">*</span></label>
        <input type="password" id="password" name="password" required autocomplete="current-password" placeholder="••••••••">
      </div>
      <button type="submit" class="btn btn-primary btn-block" style="padding:12px">Masuk ke Dashboard →</button>
    </form>

    <div class="demo-box">
      <strong>Akun demo awal</strong> (ganti setelah login pertama):<br>
      <code>admin</code> / <code>admin123</code> (Administrator) ·
      <code>manager</code> / <code>manager123</code> ·
      <code>operator</code> / <code>operator123</code> ·
      <code>viewer</code> / <code>viewer123</code>
    </div>
    <p class="small muted" style="margin-top:14px;text-align:center">Lupa password? Hubungi administrator gudang Anda.</p>
  </section>
</div>
</body>
</html>
