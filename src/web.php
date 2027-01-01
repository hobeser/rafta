<?php
declare(strict_types=1);
// Sessions, access control and page helpers.

function start_web(): void {
    $https = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off';
    session_name(getenv('RAFTA_DEMO') === '1' ? 'rafta_demo' : 'rafta');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https, 'path' => '/']);
    ini_set('session.use_strict_mode', '1');
    session_start();
    header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');
    date_default_timezone_set(setting('timezone', 'Europe/Istanbul'));
    if (isset($_GET['lang'], LANGS[$_GET['lang']])) {
        $_SESSION['lang'] = $_GET['lang'];
        setcookie('lang', $_GET['lang'], ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax', 'secure' => $https, 'httponly' => true]);
    }
    lang((string)($_SESSION['lang'] ?? $_COOKIE['lang'] ?? setting('lang', browser_lang($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''))));
}
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function check_csrf(): void {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(csrf(), $_POST['csrf'])) throw new UserError('err_form');
}
function post(string $k): string { $v = $_POST[$k] ?? ''; return is_string($v) ? $v : ''; }
function get(string $k): string { $v = $_GET[$k] ?? ''; return is_string($v) ? $v : ''; }
function url(string $p, array $q = []): string { return 'index.php?' . http_build_query(['p' => $p] + $q); }
function go(string $p, array $q = []): never { header('Location: ' . url($p, $q)); exit; }
function flash(string $key, array $p = [], string $type = 'ok'): void { $_SESSION['flash'] = [$type, t($key, $p)]; }

function user(): ?array {
    static $u = false;
    if ($u === false) $u = isset($_SESSION['uid']) ? row('SELECT id,username,role,branch_id FROM users WHERE id=? AND active=1', [$_SESSION['uid']]) : null;
    return $u;
}
function uid(): int { return (int)user()['id']; }
function is_admin(): bool { return (user()['role'] ?? '') === 'admin'; }
function need_admin(): void { if (!is_admin()) throw new UserError('err_admin'); }
function branches(bool $all = false): array { return rows('SELECT * FROM branches' . ($all ? '' : ' WHERE active=1') . ' ORDER BY id'); }

/** Staff always work in their own branch; admins can switch. */
function branch(): int {
    if (!is_admin()) return (int)user()['branch_id'];
    $ids = array_map('intval', array_column(branches(), 'id'));
    if (in_array((int)get('branch'), $ids, true)) $_SESSION['branch'] = (int)get('branch');
    return in_array((int)($_SESSION['branch'] ?? 0), $ids, true) ? (int)$_SESSION['branch'] : ($ids[0] ?? 0);
}
/** Branch for lists and reports: null means every branch, which only admins may see. */
function list_branch(): ?int { return is_admin() ? ((int)get('b') ?: null) : (int)user()['branch_id']; }

function login(string $name, string $pass): void {
    $who = hash('sha256', mb_strtolower($name) . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
    q('DELETE FROM login_attempts WHERE at<?', [time() - 900]);
    if ((int)val('SELECT COUNT(*) FROM login_attempts WHERE who=?', [$who]) >= 8) throw new UserError('err_wait');
    $u = row('SELECT * FROM users WHERE username=? AND active=1', [$name]);
    // Checking a dummy hash keeps the timing equal when the user does not exist.
    $ok = password_verify($pass, $u['password'] ?? '$2y$12$usesomesillystringforsalt.u8zZ7l2q0m0mYfX3Q1b1y7dJwYw0e');
    if (!$u || !$ok) { q('INSERT INTO login_attempts(who,at) VALUES(?,?)', [$who, time()]); throw new UserError('err_login'); }
    q('DELETE FROM login_attempts WHERE who=?', [$who]);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id']; unset($_SESSION['csrf'], $_SESSION['branch']);
}
function save_user(?int $id, string $name, string $pass, string $role, ?int $branch): void {
    if (!preg_match('/^[\p{L}\p{N}._-]{2,40}$/u', $name)) throw new UserError('err_username');
    if (($id === null || $pass !== '') && strlen($pass) < 8) throw new UserError('err_password');
    if (!in_array($role, ['admin', 'staff'], true)) throw new UserError('err_form');
    if ($role === 'staff' && !val('SELECT 1 FROM branches WHERE id=?', [$branch])) throw new UserError('err_branch');
    if (val('SELECT 1 FROM users WHERE username=? AND id<>?', [$name, $id ?? 0])) throw new UserError('err_user_taken');
    if ($id === null) { q('INSERT INTO users(username,password,role,branch_id) VALUES(?,?,?,?)', [$name, password_hash($pass, PASSWORD_DEFAULT), $role, $branch]); return; }
    q('UPDATE users SET username=?,role=?,branch_id=? WHERE id=?', [$name, $role, $branch, $id]);
    if ($pass !== '') q('UPDATE users SET password=? WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
}
/** On a server, first-run setup needs a code that only someone with file access can read. */
function setup_code(): ?string {
    if (PHP_SAPI === 'cli-server' && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) return null;
    $f = ROOT . '/data/setup-code.txt';
    if (!is_file($f)) { file_put_contents($f, bin2hex(random_bytes(6)) . "\n", LOCK_EX); @chmod($f, 0600); }
    return trim((string)file_get_contents($f));
}
/** Only admins may download the complete database; the temporary file is outside the public web root. */
function backup_download(): never {
    need_admin();
    $path = backup_database();
    try {
        ignore_user_abort(true); // Finish cleaning up even if the browser cancels the download.
        session_write_close();
        header('Content-Type: application/vnd.sqlite3');
        header('Content-Disposition: attachment; filename="rafta-backup-' . date('Y-m-d-His') . '.sqlite"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
    } finally {
        @unlink($path);
    }
    exit;
}

function csv_out(string $name, array $head, iterable $data): never {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, $head, ';', '"', '');
    foreach ($data as $r) fputcsv($o, array_map('csv_safe', array_values($r)), ';', '"', '');
    exit;
}
function render(string $view, array $data = []): never {
    extract($data, EXTR_SKIP);
    ob_start(); require ROOT . "/views/$view.php"; $content = ob_get_clean();
    $flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
    require ROOT . '/views/layout.php'; exit;
}
function options(array $list, mixed $sel, string $k = 'id', string $v = 'name'): string {
    $o = ''; foreach ($list as $x) $o .= '<option value="' . h($x[$k]) . '"' . ((string)$x[$k] === (string)$sel ? ' selected' : '') . '>' . h($x[$v]) . '</option>';
    return $o;
}
