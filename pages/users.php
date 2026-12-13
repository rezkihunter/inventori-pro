<?php
declare(strict_types=1);
require_can(['admin']);
$pdo = db();
$me = current_user();

$roleLabels = ['admin' => 'Administrator', 'manager' => 'Manajer Gudang', 'operator' => 'Operator Gudang', 'viewer' => 'Viewer (Baca Saja)'];
$roleHelp = [
    'admin' => 'Akses penuh: semua menu, manajemen user & pengaturan.',
    'manager' => 'Manajer: operasional penuh, laporan & audit, persetujuan opname/transfer. Tidak mengelola user/pengaturan.',
    'operator' => 'Operator gudang: transaksi harian (masuk/keluar/transfer/opname/PO & penerimaan).',
    'viewer' => 'Hanya melihat dashboard, stok, kartu stok, dan laporan.',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = post_str('action');
    $id = post_int('id');

    if ($act === 'delete') {
        if ($id === (int)$me['id']) { flash('error', 'Anda tidak dapat menghapus akun yang sedang login.'); back('index.php?page=users'); }
        $st = $pdo->prepare("SELECT role FROM users WHERE id=?");
        $st->execute([$id]);
        $r = $st->fetchColumn();
        if ($r === 'admin') {
            $c = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND aktif=1")->fetchColumn();
            if ($c <= 1) { flash('error', 'Tidak dapat menghapus: ini satu-satunya administrator aktif.'); back('index.php?page=users'); }
        }
        $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$id]);
        audit('delete_user', 'users', (string)$id);
        flash('success', 'User berhasil dihapus.');
        redirect('index.php?page=users');
    }

    if ($act === 'toggle') {
        if ($id === (int)$me['id']) { flash('error', 'Anda tidak dapat menonaktifkan akun sendiri.'); back('index.php?page=users'); }
        $st = $pdo->prepare("SELECT role,aktif FROM users WHERE id=?");
        $st->execute([$id]);
        $u = $st->fetch();
        if ($u && $u['role'] === 'admin' && !empty($u['aktif'])) {
            $c = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND aktif=1")->fetchColumn();
            if ($c <= 1) { flash('error', 'Tidak dapat menonaktifkan satu-satunya administrator aktif.'); back('index.php?page=users'); }
        }
        $pdo->prepare("UPDATE users SET aktif = 1 - aktif WHERE id=?")->execute([$id]);
        audit('toggle_user', 'users', (string)$id);
        back('index.php?page=users');
    }

    if ($act === 'save') {
        $username = post_str('username');
        $name = post_str('name');
        $email = post_str('email');
        $phone = post_str('phone');
        $role = post_str('role', 'viewer');
        $password = (string)($_POST['password'] ?? '');
        $aktif = isset($_POST['aktif']) ? 1 : 0;
        try {
            if ($username === '' || $name === '') throw new RuntimeException('Username dan Nama lengkap wajib diisi.');
            if (!in_array($role, array_keys($roleLabels), true)) throw new RuntimeException('Peran tidak valid.');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Format email tidak valid.');
            if ($id === 0 && strlen($password) < 8) throw new RuntimeException('Password user baru minimal 8 karakter.');
            if ($password !== '' && strlen($password) < 8) throw new RuntimeException('Password baru minimal 8 karakter.');
            if ($id === (int)$me['id'] && $aktif === 0) throw new RuntimeException('Anda tidak dapat menonaktifkan akun sendiri.');
            if ($id > 0) {
                $st = $pdo->prepare("SELECT role,aktif FROM users WHERE id=?");
                $st->execute([$id]);
                $old = $st->fetch();
                if ($old && $old['role'] === 'admin' && !empty($old['aktif']) && ($role !== 'admin' || $aktif === 0)) {
                    $c = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND aktif=1")->fetchColumn();
                    if ($c <= 1) throw new RuntimeException('Tidak dapat menurunkan/menonaktifkan satu-satunya administrator aktif.');
                }
                if ($password !== '') {
                    $pdo->prepare("UPDATE users SET username=?,name=?,email=?,phone=?,role=?,aktif=?,password_hash=? WHERE id=?")
                        ->execute([$username, $name, $email ?: null, $phone ?: null, $role, $aktif, password_hash($password, PASSWORD_DEFAULT), $id]);
                } else {
                    $pdo->prepare("UPDATE users SET username=?,name=?,email=?,phone=?,role=?,aktif=? WHERE id=?")
                        ->execute([$username, $name, $email ?: null, $phone ?: null, $role, $aktif, $id]);
                }
                audit('update_user', 'users', (string)$id, $username . ' (' . $role . ')');
                flash('success', 'User <strong>' . e($name) . '</strong> berhasil diperbarui.');
            } else {
                $pdo->prepare("INSERT INTO users (username,password_hash,name,email,phone,role,aktif) VALUES (?,?,?,?,?,?,?)")
                    ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $name, $email ?: null, $phone ?: null, $role, $aktif]);
                $newId = (int)$pdo->lastInsertId();
                audit('create_user', 'users', (string)$newId, $username . ' (' . $role . ')');
                flash('success', 'User <strong>' . e($name) . '</strong> (' . e($roleLabels[$role]) . ') berhasil dibuat.');
            }
        } catch (Throwable $ex) {
            flash('error', e(str_contains(strtolower($ex->getMessage()), 'duplicate') ? 'Username sudah digunakan user lain.' : $ex->getMessage()));
            back('index.php?page=users' . ($id ? '&action=edit&id=' . $id : '&action=create'));
        }
        redirect('index.php?page=users');
    }
    redirect('index.php?page=users');
}

$actionGet = get_str('action');
$edit = null;
if ($actionGet === 'edit') {
    $st = $pdo->prepare("SELECT * FROM users WHERE id=?");
    $st->execute([(int)($_GET['id'] ?? 0)]);
    $edit = $st->fetch() ?: null;
}
$showForm = in_array($actionGet, ['create', 'edit'], true);
$users = $pdo->query("SELECT * FROM users ORDER BY role='admin' DESC, name ASC")->fetchAll();

page_head('Manajemen User', 'Kelola akun pengguna dan peran akses (RBAC): Administrator, Manajer, Operator Gudang, dan Viewer.',
    '<a class="btn btn-primary" href="index.php?page=users&action=create">+ User Baru</a>');
?>

<?php if ($showForm) : ?>
<section class="card">
  <h3><?= $edit ? 'Ubah User' : 'Tambah User Baru' ?></h3>
  <p class="card-sub">Password disimpan ter-hash (bcrypt) dan tidak pernah ditampilkan kembali. Kosongkan password saat mengubah user untuk mempertahankannya.</p>
  <form method="post" action="index.php?page=users">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-grid">
      <div class="field"><label for="username">Username <span class="req">*</span></label><input type="text" id="username" name="username" required value="<?= e($edit['username'] ?? '') ?>" autocomplete="off"></div>
      <div class="field"><label for="name">Nama Lengkap <span class="req">*</span></label><input type="text" id="name" name="name" required value="<?= e($edit['name'] ?? '') ?>"></div>
      <div class="field"><label for="email">Email</label><input type="email" id="email" name="email" value="<?= e($edit['email'] ?? '') ?>"></div>
      <div class="field"><label for="phone">Telepon</label><input type="text" id="phone" name="phone" value="<?= e($edit['phone'] ?? '') ?>"></div>
      <div class="field"><label for="role">Peran / Role <span class="req">*</span></label>
        <select id="role" name="role" required>
          <?php foreach ($roleLabels as $v => $lab) : ?><option value="<?= e($v) ?>"<?= (($edit['role'] ?? 'viewer') === $v) ? ' selected' : '' ?>><?= e($lab) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label for="password">Password <?= $edit ? '<span class="muted">(kosongkan bila tetap)</span>' : '<span class="req">*</span>' ?></label>
        <input type="password" id="password" name="password" <?= $edit ? '' : 'required' ?> minlength="8" autocomplete="new-password" placeholder="Minimal 8 karakter"></div>
      <div class="field"><label class="check" style="padding-top:26px"><input type="checkbox" name="aktif" value="1" <?= (!$edit || !empty($edit['aktif'])) ? 'checked' : '' ?>> Akun aktif (dapat login)</label></div>
    </div>
    <div class="alert alert-info mt">
      <?php foreach ($roleHelp as $r => $h) echo '<div><strong>' . e($roleLabels[$r]) . ':</strong> ' . e($h) . '</div>'; ?>
    </div>
    <div class="flex"><button class="btn btn-primary" type="submit">✓ Simpan User</button><a class="btn btn-outline" href="index.php?page=users">Batal</a></div>
  </form>
</section>
<?php endif; ?>

<section class="card">
  <h3>Daftar User</h3>
  <div class="table-wrap mt"><table><thead><tr><th>Nama</th><th>Username</th><th>Email / Telepon</th><th>Peran</th><th>Login Terakhir</th><th class="center">Status</th><th class="num">Aksi</th></tr></thead><tbody>
  <?php foreach ($users as $u) : ?>
    <tr>
      <td><div class="prod-cell"><span class="avatar sm"><?= e(strtoupper(substr($u['name'], 0, 1))) ?></span><span><strong><?= e($u['name']) ?></strong><?= (int)$u['id'] === (int)$me['id'] ? ' <span class="badge badge-plain">Anda</span>' : '' ?></span></div></td>
      <td><?= e($u['username']) ?></td>
      <td class="small"><?= e($u['email'] ?? '-') ?><br><span class="muted"><?= e($u['phone'] ?? '') ?></span></td>
      <td><span class="badge" style="--badge:<?= $u['role'] === 'admin' ? '#7c3aed' : ($u['role'] === 'manager' ? '#2563eb' : ($u['role'] === 'operator' ? '#0f766e' : '#64748b')) ?>"><?= e($roleLabels[$u['role']] ?? $u['role']) ?></span></td>
      <td class="small muted"><?= e(fmt_datetime($u['last_login_at'])) ?></td>
      <td class="center"><?= !empty($u['aktif']) ? '<span class="badge" style="--badge:#059669">Aktif</span>' : '<span class="badge" style="--badge:#94a3b8">Nonaktif</span>' ?></td>
      <td><div class="row-actions">
        <a class="btn btn-sm btn-outline" href="index.php?page=users&action=edit&id=<?= (int)$u['id'] ?>">Ubah</a>
        <form method="post" action="index.php?page=users" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn btn-sm btn-outline js-confirm" type="submit" data-confirm="<?= !empty($u['aktif']) ? 'Nonaktifkan user ini? Ia tidak akan dapat login.' : 'Aktifkan user ini kembali?' ?>"><?= !empty($u['aktif']) ? 'Nonaktifkan' : 'Aktifkan' ?></button></form>
        <form method="post" action="index.php?page=users" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn btn-sm btn-danger js-confirm" type="submit" data-confirm="Hapus user ini permanen? Riwayat auditnya tetap tersimpan tanpa tautan user.">Hapus</button></form>
      </div></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
</section>
