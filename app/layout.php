<?php
declare(strict_types=1);

function icon(string $name): string
{
    $paths = [
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'box' => '<path d="M21 8l-9-5-9 5v8l9 5 9-5V8z"/><path d="M3 8l9 5 9-5"/><path d="M12 13v8"/>',
        'in' => '<path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M4 21h16"/>',
        'out' => '<path d="M12 15V3"/><path d="M7 8l5-5 5 5"/><path d="M4 21h16"/>',
        'swap' => '<path d="M4 7h13"/><path d="M14 4l3 3-3 3"/><path d="M20 17H7"/><path d="M10 14l-3 3 3 3"/>',
        'clip' => '<rect x="6" y="4" width="12" height="17" rx="2"/><path d="M9 4a3 3 0 0 1 6 0"/><path d="M9 11h6M9 15h4"/>',
        'doc' => '<path d="M6 2h9l5 5v15H6z"/><path d="M14 2v6h6"/><path d="M9 13h6M9 17h6"/>',
        'truck' => '<path d="M1 5h13v11H1z"/><path d="M14 9h4l3 3v4h-7z"/><circle cx="6" cy="19" r="1.8"/><circle cx="17" cy="19" r="1.8"/>',
        'tag' => '<path d="M20 12l-8 8-9-9V4h7l10 8z"/><circle cx="7.5" cy="7.5" r="1.2"/>',
        'layers' => '<path d="M12 2l9 5-9 5-9-5 9-5z"/><path d="M3 12l9 5 9-5"/><path d="M3 17l9 5 9-5"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.2 3.4-5 6.5-5s5.7 1.8 6.5 5"/><path d="M16 5.2a3.5 3.5 0 0 1 0 5.6"/><path d="M17.5 15.3c2 .6 3.4 2.2 4 4.7"/>',
        'chart' => '<path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-7"/><path d="M22 20H2"/>',
        'gear' => '<circle cx="12" cy="12" r="3.2"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M19.1 4.9L17 7M7 17l-2.1 2.1"/>',
        'shield' => '<path d="M12 2l8 3v6c0 5-3.5 9.4-8 11-4.5-1.6-8-6-8-11V5l8-3z"/><path d="M9 12l2 2 4-4"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c.9-3.8 4-6 8-6s7.1 2.2 8 6"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
        'bell' => '<path d="M18 8a6 6 0 1 0-12 0c0 7-3 8-3 8h18s-3-1-3-8"/><path d="M10.3 21a2 2 0 0 0 3.4 0"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'warehouse' => '<path d="M3 21V9l9-6 9 6v12"/><path d="M7 21v-7h10v7"/><path d="M7 17h10"/>',
        'barcode' => '<path d="M4 4v16M8 4v16M12 4v16M15 4v16M19 4v16"/>',
        'card' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
    ];
    $p = $paths[$name] ?? $paths['grid'];
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

function layout_top(string $title, string $activePage): void
{
    $user = current_user();
    $company = setting('company_name', APP_NAME);
    $tagline = setting('company_tagline', 'Sistem Manajemen Inventori & Gudang');

    $lowCount = 0;
    try {
        $lowCount = (int)db()->query("SELECT COUNT(*) FROM products p WHERE p.aktif=1 AND p.reorder_point>0 AND COALESCE((SELECT SUM(s.qty) FROM stocks s WHERE s.product_id=p.id),0) <= p.reorder_point")->fetchColumn();
    } catch (Throwable) {
    }

    $role = user_role();
    $menu = [
        ['Group', null, null, null, null],
        ['Dashboard', 'dashboard', 'grid', ['admin','manager','operator','viewer'], null],
        ['— STOK & GUDANG —', null, null, null, null],
        ['Stok per Gudang', 'stocks', 'layers', ['admin','manager','operator','viewer'], null],
        ['Barang Masuk', 'stock_in', 'in', ['admin','manager','operator'], null],
        ['Barang Keluar', 'stock_out', 'out', ['admin','manager','operator'], null],
        ['Transfer Antar Gudang', 'transfers', 'swap', ['admin','manager','operator'], null],
        ['Stock Opname', 'opname', 'clip', ['admin','manager','operator'], null],
        ['Kartu Stok & Mutasi', 'movements', 'doc', ['admin','manager','operator','viewer'], null],
        ['— PEMBELIAN —', null, null, null, null],
        ['Purchase Order', 'purchases', 'truck', ['admin','manager','operator'], null],
        ['— MASTER DATA —', null, null, null, null],
        ['Produk', 'products', 'box', ['admin','manager','operator','viewer'], null],
        ['Kategori', 'categories', 'tag', ['admin','manager','operator'], null],
        ['Satuan', 'units', 'layers', ['admin','manager','operator'], null],
        ['Gudang / Lokasi', 'warehouses', 'warehouse', ['admin','manager','operator'], null],
        ['Supplier', 'suppliers', 'truck', ['admin','manager','operator'], null],
        ['Pelanggan / Departemen', 'customers', 'users', ['admin','manager','operator'], null],
        ['— ANALISIS —', null, null, null, null],
        ['Laporan', 'reports', 'chart', ['admin','manager','operator','viewer'], null],
        ['Label Barcode', 'labels', 'barcode', ['admin','manager','operator'], null],
        ['— SISTEM —', null, null, null, null],
        ['Manajemen User', 'users', 'users', ['admin'], null],
        ['Audit Log', 'audit', 'shield', ['admin','manager'], null],
        ['Pengaturan Perusahaan', 'settings', 'gear', ['admin'], null],
        ['Profil Saya', 'profile', 'user', ['admin','manager','operator','viewer'], null],
    ];
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — <?= e($company) ?></title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%230f766e'/%3E%3Cpath d='M8 22V12h4v10H8zm6 0V8h4v14h-4zm6 0v-7h4v7h-4z' fill='white'/%3E%3C/svg%3E">
<link rel="stylesheet" href="assets/css/style.css?v=1">
</head>
<body>
<div class="shell">
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <div class="brand-mark">▥</div>
      <div class="brand-text">
        <strong><?= e($company) ?></strong>
        <span><?= e($tagline) ?></span>
      </div>
      <button type="button" class="sidebar-close" id="sidebarClose" aria-label="Tutup menu">×</button>
    </div>
    <nav class="nav">
      <?php foreach ($menu as [$label, $page, $ic, $roles]) : ?>
        <?php if ($page === null) : ?>
          <div class="nav-group"><?= e($label) ?></div>
        <?php elseif (in_array($role, $roles ?? [], true)) : ?>
          <a class="nav-item<?= $activePage === $page ? ' active' : '' ?>" href="index.php?page=<?= e($page) ?>">
            <?= icon($ic ?? 'grid') ?><span><?= e($label) ?></span>
            <?php if ($page === 'reports' && $lowCount > 0) : ?><em class="nav-badge"><?= $lowCount ?></em><?php endif; ?>
          </a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">
      <div class="side-user">
        <span class="avatar"><?= e(strtoupper(substr($user['name'] ?? 'U', 0, 1))) ?></span>
        <div><strong><?= e($user['name'] ?? '') ?></strong><small><?= e(ucfirst($role)) ?> · <?= e($user['username'] ?? '') ?></small></div>
      </div>
      <form method="post" action="index.php?page=logout" class="logout-form">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-ghost-light btn-block"><?= icon('logout') ?> Keluar</button>
      </form>
    </div>
  </aside>
  <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

  <div class="main">
    <header class="topbar">
      <button type="button" class="icon-btn only-mobile" id="sidebarToggle" aria-label="Buka menu"><?= icon('menu') ?></button>
      <div class="topbar-title">
        <h1><?= e($title) ?></h1>
        <p><?php
            $hariId = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
            $bulanId = [1 => 'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
            $tglId = $hariId[(int)date('N')] . ', ' . (int)date('j') . ' ' . $bulanId[(int)date('n')] . ' ' . date('Y');
            echo e($tglId);
        ?> · <?= e(setting('company_name', APP_NAME)) ?></p>
      </div>
      <form class="global-search" method="get" action="index.php">
        <input type="hidden" name="page" value="products">
        <?= icon('search') ?>
        <input type="search" name="q" placeholder="Cari produk, SKU, atau barcode… (Enter)" value="<?= e(get_str('q')) ?>">
      </form>
      <?php if ($lowCount > 0) : ?>
        <a class="icon-btn has-badge" href="index.php?page=reports&type=lowstock" title="Stok menipis / perlu reorder"><?= icon('bell') ?><span class="dot-badge"><?= $lowCount ?></span></a>
      <?php endif; ?>
      <a class="user-chip" href="index.php?page=profile">
        <span class="avatar sm"><?= e(strtoupper(substr($user['name'] ?? 'U', 0, 1))) ?></span>
        <span class="user-chip-text"><strong><?= e($user['name'] ?? '') ?></strong><small><?= e(ucfirst($role)) ?></small></span>
      </a>
    </header>

    <?php $flash = pull_flash(); ?>
    <?php if ($flash) : ?>
      <div class="toast <?= e($flash['type']) ?>" role="alert" id="toast">
        <span><?= e($flash['type'] === 'success' ? '✓' : ($flash['type'] === 'error' ? '!' : 'i')) ?></span>
        <p><?= $flash['msg'] ?></p>
        <button type="button" class="toast-x" onclick="document.getElementById('toast').remove()" aria-label="Tutup">×</button>
      </div>
    <?php endif; ?>

    <main class="content">
<?php
}

function layout_bottom(): void
{
    ?>
    </main>
    <footer class="footer">
      <span><?= e(setting('company_name', APP_NAME)) ?> · Inventori Pro v1.0</span>
      <span>Database MySQL · PHP <?= e(PHP_VERSION) ?></span>
    </footer>
  </div>
</div>
<script src="assets/js/app.js?v=1"></script>
</body>
</html>
<?php
}

/** Kepala halaman konten: judul + deskripsi + tombol aksi (HTML mentah aman dari kode sendiri). */
function page_head(string $title, string $desc = '', string $actionsHtml = ''): void
{
    echo '<div class="page-head"><div><h2>' . e($title) . '</h2>';
    if ($desc !== '') echo '<p>' . e($desc) . '</p>';
    echo '</div>';
    if ($actionsHtml !== '') echo '<div class="page-actions">' . $actionsHtml . '</div>';
    echo '</div>';
}
