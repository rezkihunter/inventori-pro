<?php
declare(strict_types=1);
require_can(['admin']);
$pdo = db();

$keys = [
    'company_name' => ['Nama Perusahaan', 'text', true, 'Tampil di sidebar, halaman login, dan dokumen cetak PO.'],
    'company_tagline' => ['Tagline', 'text', false, 'Subjudul di bawah nama perusahaan.'],
    'company_address' => ['Alamat Perusahaan', 'text', false, 'Dicetak pada dokumen PO.'],
    'company_phone' => ['Telepon Perusahaan', 'text', false, ''],
    'company_email' => ['Email Perusahaan', 'text', false, ''],
    'currency_symbol' => ['Simbol Mata Uang', 'text', false, 'Saat ini aplikasi menampilkan format Rupiah (Rp).'],
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach (array_keys($keys) as $k) {
        set_setting($k, post_str($k));
    }
    audit('update_settings', 'settings', '', 'Pengaturan perusahaan diperbarui');
    flash('success', 'Pengaturan perusahaan berhasil disimpan dan berlaku pada seluruh aplikasi.');
    redirect('index.php?page=settings');
}

page_head('Pengaturan Perusahaan', 'Identitas perusahaan yang tampil di seluruh aplikasi dan dokumen cetak (PO, label).');
?>
<section class="card" style="max-width:820px">
  <form method="post" action="index.php?page=settings">
    <?= csrf_field() ?>
    <div class="form-grid" style="grid-template-columns:1fr 1fr">
      <?php foreach ($keys as $k => [$label, $ftype, $req, $help]) : ?>
        <div class="field">
          <label for="set_<?= e($k) ?>"><?= e($label) ?> <?= $req ? '<span class="req">*</span>' : '' ?></label>
          <input type="text" id="set_<?= e($k) ?>" name="<?= e($k) ?>" value="<?= e(setting($k)) ?>" <?= $req ? 'required' : '' ?>>
          <?php if ($help) : ?><div class="help"><?= e($help) ?></div><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="flex mt"><button class="btn btn-primary" type="submit">✓ Simpan Pengaturan</button></div>
  </form>
</section>

<section class="card" style="max-width:820px">
  <h3>Informasi Sistem</h3>
  <dl class="kv mt">
    <dt>Versi Aplikasi</dt><dd>Inventori Pro v1.0</dd>
    <dt>PHP</dt><dd><?= e(PHP_VERSION) ?></dd>
    <dt>Database</dt><dd>MySQL — host <?= e(DB_HOST) ?>:<?= e(DB_PORT) ?>, database <strong><?= e(DB_NAME) ?></strong>, user <?= e(DB_USER) ?></dd>
    <dt>Zona Waktu</dt><dd><?= e(APP_TIMEZONE) ?></dd>
    <dt>Mode</dt><dd><?= e(APP_ENV) ?><?= APP_DEBUG ? ' (debug aktif — matikan di produksi)' : '' ?></dd>
  </dl>
  <p class="small muted mt">Kredensial database diatur pada file <code>.env</code> di server (tidak diubah dari halaman ini demi keamanan). Pastikan file tersebut <strong>tidak</strong> ter-commit ke GitHub dan hak aksesnya terbatas.</p>
</section>
