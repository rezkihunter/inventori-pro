<?php
declare(strict_types=1);

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function rp(float $n): string
{
    return 'Rp ' . number_format($n, 0, ',', '.');
}

function fmt_qty(float $n): string
{
    $s = number_format($n, 3, ',', '.');
    $s = rtrim(rtrim($s, '0'), ',');
    return $s === '' || $s === '-' ? '0' : $s;
}

function fmt_date(?string $d): string
{
    if (!$d) return '-';
    $ts = strtotime($d);
    if ($ts === false) return e($d);
    $bulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    return (int)date('j', $ts) . ' ' . $bulan[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}

function fmt_datetime(?string $d): string
{
    if (!$d) return '-';
    $ts = strtotime($d);
    return $ts === false ? e($d) : date('d/m/Y H:i', $ts);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $t = $_POST['_csrf'] ?? '';
    if (!is_string($t) || $t === '' || !hash_equals($_SESSION['csrf'] ?? '', $t)) {
        http_response_code(419);
        exit('Token formulir tidak valid / kedaluwarsa. Silakan muat ulang halaman lalu coba lagi.');
    }
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function pull_flash(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($f) ? $f : null;
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function back(string $fallback = 'index.php'): never
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    // Hanya izinkan referer lokal (hindari open-redirect)
    if (is_string($ref) && str_contains($ref, 'index.php')) {
        redirect($ref);
    }
    redirect($fallback);
}

function post_str(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function post_float(string $key, float $default = 0): float
{
    $v = $_POST[$key] ?? '';
    if (is_string($v)) {
        $v = str_replace(['.', ',', ' '], '', $v) === $v ? $v : str_replace(',', '.', str_replace('.', '', $v));
        // Nilai dari form kami memakai titik desimal; pembersih di atas aman untuk input angka polos.
        $raw = trim((string)($_POST[$key] ?? ''));
        $v = str_replace(',', '.', $raw);
    }
    return is_numeric($v) ? (float)$v : $default;
}

function post_int(string $key, int $default = 0): int
{
    $v = $_POST[$key] ?? $default;
    return is_numeric($v) ? (int)$v : $default;
}

function get_str(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function current_user(): ?array
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

function user_role(): string
{
    return current_user()['role'] ?? 'guest';
}

function can(array $roles): bool
{
    return in_array(user_role(), $roles, true);
}

function require_can(array $roles): void
{
    if (!can($roles)) {
        http_response_code(403);
        exit('Akses ditolak untuk peran Anda. Hubungi administrator gudang bila membutuhkan akses ini.');
    }
}

function audit(string $action, ?string $entity = null, ?string $entityId = null, ?string $detail = null): void
{
    try {
        $u = current_user();
        db()->prepare("INSERT INTO audit_logs (user_id,username,action,entity,entity_id,detail,ip_address) VALUES (?,?,?,?,?,?,?)")
            ->execute([$u['id'] ?? null, $u['username'] ?? null, $action, $entity, $entityId, $detail, $_SERVER['REMOTE_ADDR'] ?? null]);
    } catch (Throwable) {
        // Audit tidak boleh menggagalkan transaksi utama.
    }
}

function setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (db()->query("SELECT setting_key, setting_value FROM settings") as $r) {
                $cache[$r['setting_key']] = $r['setting_value'];
            }
        } catch (Throwable) {
            $cache = [];
        }
    }
    $v = $cache[$key] ?? $default;
    return $v === null ? $default : (string)$v;
}

function set_setting(string $key, string $value): void
{
    db()->prepare("INSERT INTO settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")
        ->execute([$key, $value]);
}

/** Pagination: hitung offset & total halaman dari parameter ?perPage / ?hal */
function paginate(int $total, int $perPage = 15): array
{
    $perPage = max(5, min(100, $perPage));
    $pages = max(1, (int)ceil($total / $perPage));
    $hal = max(1, min($pages, (int)($_GET['hal'] ?? 1)));
    return ['per' => $perPage, 'pages' => $pages, 'hal' => $hal, 'offset' => ($hal - 1) * $perPage, 'total' => $total];
}

function pagination_links(array $pg, array $params): string
{
    if ($pg['pages'] <= 1) {
        return '';
    }
    $html = '<nav class="pagination" aria-label="Halaman">';
    for ($i = 1; $i <= $pg['pages']; $i++) {
        if ($pg['pages'] > 9 && $i > 3 && $i < $pg['pages'] - 2 && abs($i - $pg['hal']) > 2) {
            if ($i === 4 || abs($i - $pg['hal']) === 3) $html .= '<span class="page-dot">…</span>';
            continue;
        }
        $q = $params; $q['hal'] = $i;
        $cls = $i === $pg['hal'] ? ' class="active"' : '';
        $html .= '<a' . $cls . ' href="index.php?' . e(http_build_query($q)) . '">' . $i . '</a>';
    }
    return $html . '</nav>';
}

/** Barcode Code-39 sebagai SVG (tanpa library eksternal). Karakter di luar rangkaian Code-39 diganti '-'. */
function barcode39_svg(string $code, int $height = 44, float $barW = 2.2): string
{
    static $map = [
        '0'=>'nnnwwnwnn','1'=>'wnnwnnnnw','2'=>'nnwwnnnnw','3'=>'wnwwnnnnn','4'=>'nnnwwnnnw','5'=>'wnnwwnnnn',
        '6'=>'nnwwnnnwn','7'=>'nnnwnnwnw','8'=>'wnnwnnwnn','9'=>'nnwwnnwnn','A'=>'wnnnnwnnw','B'=>'nnwnnwnnw',
        'C'=>'wnwnnwnnn','D'=>'nnnnwwnnw','E'=>'wnnnwwnnn','F'=>'nnwnwwnnn','G'=>'nnnnnwwnw','H'=>'wnnnnwwnn',
        'I'=>'nnwnnwwnn','J'=>'nnnnwwwnn','K'=>'wnnnnnnww','L'=>'nnwnnnnww','M'=>'wnwnnnnwn','N'=>'nnnnwnnww',
        'O'=>'wnnnwnnwn','P'=>'nnwnwnnwn','Q'=>'nnnnnnwww','R'=>'wnnnnnwwn','S'=>'nnwnnnwwn','T'=>'nnnnnwwwn',
        'U'=>'wwnnnnnnw','V'=>'nwwnnnnnw','W'=>'wwwnnnnnn','X'=>'nwnwnnnnw','Y'=>'wwnwnnnnn','Z'=>'nwwnwnnnn',
        '-'=>'nwnnnnwnw','.'=>'wwnnnwnnn',' '=>'nwwnnnwnn','$'=>'nwnwnwnnn','/'=>'nwnwnnnwn','+'=>'nwnnnwnnw',
        '%'=>'nnnwnwnwn','*'=>'nwnnwnwnn',
    ];
    $code = strtoupper($code);
    $clean = '';
    foreach (str_split($code) as $ch) {
        $clean .= isset($map[$ch]) ? $ch : '-';
    }
    $seq = '*' . $clean . '*';
    $x = 0; $rects = '';
    $chars = str_split($seq);
    foreach ($chars as $ci => $ch) {
        if ($ci > 0) { $x += $barW * 1.0; } // spasi antar karakter = 1 unit
        $pattern = $map[$ch];
        foreach (str_split($pattern) as $pi => $kind) {
            $wide = $kind === 'w';
            $w = $barW * ($wide ? 2.6 : 1.0);
            if ($pi % 2 === 0) { // bar (hitam) pada posisi genap
                $rects .= '<rect x="' . round($x, 1) . '" y="0" width="' . round($w, 1) . '" height="' . $height . '" fill="#111"/>';
            }
            $x += $w;
        }
    }
    $totalW = $x + 4;
    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . round($totalW) . '" height="' . $height . '" viewBox="0 0 ' . round($totalW) . ' ' . $height . '" role="img" aria-label="Barcode ' . e($code) . '">' . $rects . '</svg>';
}

/** Unduh hasil query sebagai CSV (Excel-friendly: BOM UTF-8 + titik koma). */
function export_csv(string $filename, array $headers, array $rows): never
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers, ';');
    foreach ($rows as $r) {
        fputcsv($out, $r, ';');
    }
    fclose($out);
    exit;
}

function status_badge(string $status): string
{
    $map = [
        'draft' => ['#64748b', 'Draft'], 'ordered' => ['#2563eb', 'Dipesan'],
        'partial' => ['#d97706', 'Sebagian Diterima'], 'received' => ['#059669', 'Diterima Selesai'],
        'sent' => ['#2563eb', 'Dalam Perjalanan'], 'cancelled' => ['#dc2626', 'Dibatalkan'],
        'open' => ['#2563eb', 'Terbuka'], 'reviewed' => ['#d97706', 'Ditinjau'],
        'approved' => ['#059669', 'Disetujui'],
    ];
    [$c, $label] = $map[$status] ?? ['#64748b', $status];
    return '<span class="badge" style="--badge:' . $c . '">' . e($label) . '</span>';
}

