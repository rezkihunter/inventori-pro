<?php
declare(strict_types=1);
$pdo = db();
$me = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = post_str('action');
    if ($act === 'profile') {
        $name = post_str('name'); $email = post_str('email'); $phone = post_str('phone');
        try {
            if ($name === '') throw new RuntimeException('Nama lengkap wajib diisi.');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Format email tidak valid.');
            $pdo->prepare("UPDATE users SET name=?,email=?,phone=? WHERE id=?")->execute([$name, $email ?: null, $phone ?: null, (int)$me['id']]);
            $_SESSION['user']['name'] = $name;
            $_SESSION['user']['email'] = $email;
            audit('update_profile', 'users', (string)$me['id']);
            flash('success', 'Profil berhasil diperbarui.');
        } catch (Throwable $ex) {
            flash('error', e($ex->getMessage()));
        }
        redirect('index.php?page=profile');
    }
    if ($act === 'password') {
        $cur = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $conf = (string)($_POST['confirm_password'] ?? '');
        try {
            $st = $pdo->prepare("SELECT password_hash FROM users WHERE id=?");
            $st->execute([(int)$me['id']]);
            $hash = $st->fetchColumn();
            if (!$hash || !password_verify($cur, $hash)) throw new RuntimeException('Password saat ini salah.');
            if (strlen($new) < 8) throw new RuntimeException('Password baru minimal 8 karakter.');
            if ($new !== $conf) throw new RuntimeException('Konfirmasi password tidak sama.');
            $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([password_hash($new, PASSWORD_DEFAULT), (int)$me['id']]);
            audit('change_password', 'users', (string)$me['id']);
            flash('success', 'Password berhasil diganti. Gunakan password baru pada login berikutnya.');
        } catch (Throwable $ex) {
            flash('error', e($ex->getMessage()));
        }
        redirect('index.php?page=profile');
    }
}

$st = $pdo->prepare("SELECT * FROM users WHERE id=?");
$st->execute([(int)$me['id']]);
$u = $st->fetch();
$roleLabels = ['admin' => 'Administrator', 'manager' => 'Manajer Gudang', 'operator' => 'Operator Gudang', 'viewer' => 'Viewer (Baca Saja)'];

page_head('Profil Saya', 'Lihat peran Anda dan perbarui data pribadi / password akun.');
?>
<div class="grid-2">
<section class="card">
  <div class="prod-cell mb"><span class="avatar" style="width:52px;height:52px;font-size:20px"><?= e(strtoupper(substr($u['name'], 0, 1))) ?></span>
  <div><h3 style="margin:0"><?= e($u['name']) ?></h3><p class="card-sub" style="margin:0"><?= e($roleLabels[$u['role']] ?? $u['role']) ?> · @<?= e($u['username']) ?></p></div></div>
  <form method="post" action="index.php?page=profile">
    <?= csrf_field() ?><input type="hidden" name="action" value="profile">
    <div class="form-grid" style="grid-template-columns:1fr">
      <div class="field"><label for="name">Nama Lengkap <span class="req">*</span></label><input type="text" id="name" name="name" required value="<?= e($u['name']) ?>"></div>
      <div class="field"><label for="email">Email</label><input type="email" id="email" name="email" value="<?= e($u['email'] ?? '') ?>"></div>
      <div class="field"><label for="phone">Telepon</label><input type="text" id="phone" name="phone" value="<?= e($u['phone'] ?? '') ?>"></div>
    </div>
    <button class="btn btn-primary mt" type="submit">✓ Simpan Profil</button>
  </form>
  <dl class="kv mt">
    <dt>Login Terakhir</dt><dd><?= e(fmt_datetime($u['last_login_at'])) ?></dd>
    <dt>Akun Dibuat</dt><dd><?= e(fmt_datetime($u['created_at'])) ?></dd>
    <dt>Status</dt><dd><?= !empty($u['aktif']) ? 'Aktif' : 'Nonaktif' ?></dd>
  </dl>
</section>

<section class="card">
  <h3>Ganti Password</h3>
  <p class="card-sub">Minimal 8 karakter. Perubahan berlaku untuk login berikutnya; sesi yang sedang berjalan tetap aktif di perangkat ini.</p>
  <form method="post" action="index.php?page=profile">
    <?= csrf_field() ?><input type="hidden" name="action" value="password">
    <div class="form-grid" style="grid-template-columns:1fr">
      <div class="field"><label for="current_password">Password Saat Ini <span class="req">*</span></label><input type="password" id="current_password" name="current_password" required autocomplete="current-password"></div>
      <div class="field"><label for="new_password">Password Baru <span class="req">*</span></label><input type="password" id="new_password" name="new_password" required minlength="8" autocomplete="new-password"></div>
      <div class="field"><label for="confirm_password">Konfirmasi Password Baru <span class="req">*</span></label><input type="password" id="confirm_password" name="confirm_password" required minlength="8" autocomplete="new-password"></div>
    </div>
    <button class="btn btn-primary mt js-confirm" type="submit" data-confirm="Ganti password akun Anda sekarang?">✓ Ganti Password</button>
  </form>
</section>
</div>
