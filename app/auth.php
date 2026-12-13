<?php
declare(strict_types=1);

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('INVENTORIPRO');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}

function attempt_login(string $username, string $password): bool
{
    $st = db()->prepare("SELECT * FROM users WHERE username=? AND aktif=1 LIMIT 1");
    $st->execute([$username]);
    $u = $st->fetch();
    if (!$u || !password_verify($password, $u['password_hash'])) {
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int)$u['id'], 'username' => $u['username'], 'name' => $u['name'],
        'role' => $u['role'], 'email' => $u['email'],
    ];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    db()->prepare("UPDATE users SET last_login_at=NOW() WHERE id=?")->execute([$u['id']]);
    audit('login', 'user', (string)$u['id'], 'Login berhasil: ' . $username);
    return true;
}

function logout(): void
{
    audit('logout', 'user', (string)(current_user()['id'] ?? ''));
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', (bool)$p['secure'], (bool)$p['httponly']);
    }
    session_destroy();
}

function require_login(): void
{
    if (!current_user()) {
        redirect('index.php?page=login');
    }
}
