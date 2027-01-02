<?php
declare(strict_types=1);
// Database, settings, translation and small helpers.

const ROOT = __DIR__ . '/..';

/** An error whose translated message is safe to show to the user. */
final class UserError extends RuntimeException {
    public function __construct(public string $key, public array $params = []) { parent::__construct($key); }
}

function db(?string $path = null): PDO {
    static $pdo = null;
    if ($path !== null) $pdo = null;
    if ($pdo) return $pdo;
    $path ??= getenv('RAFTA_DB') ?: ROOT . '/data/rafta.sqlite';
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000; PRAGMA journal_mode=WAL;');
    $pdo->exec(file_get_contents(ROOT . '/schema.sql'));
    if ($path !== ':memory:') @chmod($path, 0600);
    if (!has_column('products', 'vat_rate')) add_columns();
    if (setting('search_version') !== SEARCH_VERSION) refresh_search();
    return $pdo;
}
/** Columns that tables of older versions lack. schema.sql only creates missing tables, so these are added here. */
const NEW_COLUMNS = [['sale_items', 'vat_rate', 'INTEGER'], ['sale_items', 'paid', 'INTEGER'], ['sale_items', 'vat', 'INTEGER NOT NULL DEFAULT 0'],
    ['return_items', 'vat', 'INTEGER NOT NULL DEFAULT 0'], ['products', 'vat_rate', 'INTEGER']];
function has_column(string $table, string $column): bool { return (bool)val('SELECT 1 FROM pragma_table_info(?) WHERE name=?', [$table, $column]); }
/** Adds all of them or none. Existing rows are not touched: old products and sales simply have no VAT rate. */
function add_columns(): void {
    tx(function () { foreach (NEW_COLUMNS as [$t, $c, $type]) if (!has_column($t, $c)) db()->exec("ALTER TABLE $t ADD COLUMN $c $type"); });
}
/** Make a consistent SQLite snapshot, including committed WAL data, without stopping the shop. */
function backup_database(): string {
    // The SQLite in macOS refuses a target that exists, even an empty one, so write a new file inside a private folder.
    $dir = sys_get_temp_dir() . '/rafta-' . bin2hex(random_bytes(16)); $new = "$dir/backup.sqlite"; $path = false;
    try {
        if (!mkdir($dir, 0700)) throw new RuntimeException('cannot create a temporary folder');
        q('VACUUM INTO ?', [$new]);
        @chmod($new, 0600);
        $path = tempnam(sys_get_temp_dir(), 'rafta-backup-');
        if ($path === false || !rename($new, $path)) throw new RuntimeException('cannot move the backup');
        return $path;
    } catch (Throwable $e) {
        if ($path !== false) @unlink($path);
        error_log('Rafta backup: ' . $e->getMessage());
        throw new UserError('err_backup');
    } finally {
        @unlink($new); @rmdir($dir);
    }
}

function q(string $sql, array $args = []): PDOStatement { $s = db()->prepare($sql); $s->execute($args); return $s; }
function rows(string $sql, array $a = []): array { return q($sql, $a)->fetchAll(); }
function row(string $sql, array $a = []): ?array { return q($sql, $a)->fetch() ?: null; }
function val(string $sql, array $a = []): mixed { $v = q($sql, $a)->fetchColumn(); return $v === false ? null : $v; }

/** Runs $fn while holding the write lock, so two tills can never sell the same last item. */
function tx(callable $fn): mixed {
    db()->exec('BEGIN IMMEDIATE');
    try { $r = $fn(); db()->exec('COMMIT'); return $r; }
    catch (Throwable $e) { db()->exec('ROLLBACK'); throw $e; }
}

function setting(string $k, string $default = ''): string { return (string)(val('SELECT v FROM settings WHERE k=?', [$k]) ?? $default); }
function set_setting(string $k, string $v): void { q('INSERT INTO settings(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v', [$k, $v]); }
function now(): string { return date('Y-m-d H:i:s'); }

const LANGS = ['tr' => 'Türkçe', 'en' => 'English', 'de' => 'Deutsch', 'es' => 'Español', 'fr' => 'Français'];
/** Thousands separator and decimal mark of each language. With a decimal comma the currency sign goes last. */
const NUMBERS = ['tr' => ['.', ','], 'en' => [',', '.'], 'de' => ['.', ','], 'es' => ['.', ','], 'fr' => ["\u{202F}", ',']];
function lang(?string $set = null): string {
    static $l = 'en';
    if ($set !== null && isset(LANGS[$set])) $l = $set;
    return $l;
}
/** First language in the browser's list that Rafta speaks. */
function browser_lang(string $accept): string {
    foreach (explode(',', strtolower($accept)) as $x) {
        $code = preg_split('/[-;]/', trim($x))[0];
        if (isset(LANGS[$code])) return $code;
    }
    return 'en';
}
function t(string $key, array $p = []): string {
    static $all = [];
    $all[lang()] ??= require ROOT . '/lang/' . lang() . '.php';
    $s = $all[lang()][$key] ?? $key;
    foreach ($p as $k => $v) $s = str_replace('{' . $k . '}', (string)$v, $s);
    return $s;
}
function h(mixed $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function te(string $key, array $p = []): string { return h(t($key, $p)); }

/** Letters that search treats as plain ones. Raise SEARCH_VERSION after changing this list or fold(). */
const PLAIN = ['ş' => 's', 'ğ' => 'g', 'ç' => 'c', 'ñ' => 'n', 'ß' => 'ss', 'œ' => 'oe', 'æ' => 'ae', 'ÿ' => 'y', 'ý' => 'y',
    'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
    'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
    'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u'];
const SEARCH_VERSION = '2';
/** Lower-cases and drops accents, so "İNCİR", "incir" and "ıncır" all match, and "cafe" finds "Café". */
function fold(string $s): string {
    $s = mb_strtolower(strtr($s, ['İ' => 'i', 'I' => 'i', 'ı' => 'i']), 'UTF-8');
    return preg_replace('/[\x{0300}-\x{036F}]/u', '', strtr($s, PLAIN)); // some programs write é as e + a separate accent
}
/** Rebuilds the stored search names once, when an existing shop gets a new version of fold(). */
function refresh_search(): void {
    tx(function () {
        if (setting('search_version') === SEARCH_VERSION) return;
        foreach (rows('SELECT id,name FROM products') as $p) q('UPDATE products SET name_search=? WHERE id=?', [fold($p['name']), $p['id']]);
        set_setting('search_version', SEARCH_VERSION);
    });
}

/** Money is stored as whole minor units (kuruş, cents); floats never touch it. */
function parse_money(string $s): int {
    $s = preg_replace('/[\s\x{00A0}\x{202F}₺$€£]/u', '', trim($s));
    if ($s === '') return 0;
    $c = strrpos($s, ','); $d = strrpos($s, '.');
    if ($c !== false && $d !== false) {
        $s = $c > $d ? str_replace(',', '.', str_replace('.', '', $s)) : str_replace(',', '', $s);
    } elseif ($c !== false) {
        $s = str_replace(',', '.', $s);
    } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $s) && NUMBERS[lang()][0] === '.') {
        $s = str_replace('.', '', $s);
    }
    if (!preg_match('/^(\d{1,9})(?:\.(\d{1,2}))?$/', $s, $m)) throw new UserError('err_money');
    return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '0', 2, '0');
}
/** floor($v * $part / $whole) for 0 <= $part <= $whole, worked out bit by bit so large amounts cannot overflow. */
function share(int $v, int $part, int $whole): int {
    if ($whole === 0) return 0;
    $q = $r = 0;
    foreach (str_split(decbin($v)) as $bit) { $r = $r * 2 + (int)$bit * $part; $q = $q * 2 + intdiv($r, $whole); $r %= $whole; }
    return $q;
}
/** VAT rates are stored in hundredths of a percent: 20% is 2000, 5.5% is 550. Empty means no rate, which is not the same as 0%. */
function parse_rate(string $s): ?int {
    $s = preg_replace('/[\s\x{00A0}\x{202F}%]/u', '', $s);
    if ($s === '') return null;
    if (!preg_match('/^(\d{1,3})(?:[.,](\d{1,2}))?$/', $s, $m)) throw new UserError('err_vat');
    $v = (int)$m[1] * 100 + (int)str_pad($m[2] ?? '0', 2, '0');
    return $v <= 10000 ? $v : throw new UserError('err_vat');
}
function rate_plain(?int $v): string {
    return $v === null ? '' : intdiv($v, 100) . ($v % 100 ? NUMBERS[lang()][1] . rtrim(sprintf('%02d', $v % 100), '0') : '');
}
/** The VAT inside an amount that already includes it, rounded half up. */
function vat_in(int $gross, int $rate): int { return intdiv(share($gross * 2, $rate, 10000 + $rate) + 1, 2); }
const CURRENCIES = ['TRY' => '₺', 'EUR' => '€', 'USD' => '$', 'GBP' => '£'];
function money_plain(int $v): string {
    [$group, $dec] = NUMBERS[lang()];
    return ($v < 0 ? '-' : '') . number_format(intdiv(abs($v), 100), 0, '', $group) . $dec . str_pad((string)(abs($v) % 100), 2, '0', STR_PAD_LEFT);
}
function money(int $v): string {
    $sym = CURRENCIES[setting('currency', 'TRY')] ?? '';
    return NUMBERS[lang()][1] === ',' ? money_plain($v) . ' ' . $sym : ($v < 0 ? '-' : '') . $sym . money_plain(abs($v));
}
function parse_qty(mixed $s, int $min = 1): int {
    $v = filter_var(is_string($s) ? trim($s) : $s, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => 1000000]]);
    if ($v === false) throw new UserError('err_qty');
    return $v;
}
function parse_date(?string $s, string $default): string {
    $d = DateTime::createFromFormat('!Y-m-d', (string)$s);
    return $d && $d->format('Y-m-d') === $s ? $s : $default;
}
