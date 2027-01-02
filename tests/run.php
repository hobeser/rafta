<?php
// Run with: php tests/run.php
declare(strict_types=1);
require __DIR__ . '/../src/core.php'; require __DIR__ . '/../src/stock.php';
$n = 0; $bad = 0;
function ok(bool $c, string $m): void { global $n, $bad; $n++; if (!$c) { $bad++; echo "FAIL  $m\n"; } }
function fails(string $key, callable $f): void { try { $f(); ok(false, "expected $key"); } catch (UserError $e) { ok($e->key === $key, "expected $key, got $e->key"); } }
function stock(int $p, int $b): int { return (int)val('SELECT qty FROM stock WHERE product_id=? AND branch_id=?', [$p, $b]); }
function tok(): string { return bin2hex(random_bytes(16)); }
function remove_test_db(string $path): void {
    // Windows cannot remove files that SQLite still holds open.
    db(':memory:');
    foreach ([$path, $path . '-wal', $path . '-shm'] as $file) if (is_file($file)) unlink($file);
}
if (($argv[1] ?? '') === 'sell') { // helper process for the race test
    db($argv[2]); try { make_sale(tok(), 1, 1, [[1, 1]], 0, 0); echo 'S'; } catch (UserError) { echo 'N'; } exit;
}
db(':memory:');
q("INSERT INTO branches(name) VALUES('A'),('B')"); q("INSERT INTO users(username,password,role) VALUES('u','x','admin')");

lang('tr'); foreach (['1.234,50' => 123450, '1.500' => 150000, '149,9' => 14990, '12.50' => 1250, '₺ 7' => 700, '' => 0] as $s => $v) ok(parse_money((string)$s) === $v, "tr money $s");
ok(money(123450) === '1.234,50 ₺', 'tr format');
lang('en'); foreach (['1,234.50' => 123450, '12.5' => 1250, '0.07' => 7] as $s => $v) ok(parse_money((string)$s) === $v, "en money $s");
foreach (['-5', 'abc', '1.234.5', '1e5'] as $s) fails('err_money', fn() => parse_money($s));
foreach (['de' => '1.234,50 ₺', 'es' => '1.234,50 ₺', 'fr' => "1\u{202F}234,50 ₺"] as $l => $s) { lang($l); ok(money(123450) === $s && parse_money($s) === 123450, "$l money"); }
lang('de'); ok(parse_money('1.500') === 150000, 'de thousands'); lang('fr'); fails('err_money', fn() => parse_money('1.500')); lang('en');
foreach (['tr-TR,tr;q=0.9,en;q=0.8' => 'tr', 'de-AT' => 'de', 'pt-BR,es;q=0.8' => 'es', 'fr' => 'fr', 'ja' => 'en', '' => 'en'] as $s => $l) ok(browser_lang((string)$s) === $l, "browser language $s");
ok(array_keys(NUMBERS) === array_keys(LANGS), 'every language has a number format');
ok(fold('ISPARTA İĞDE Çığ') === fold('ısparta iğde ÇIĞ'), 'Turkish case folding');
foreach (['CAFÉ Crème' => 'cafe creme', 'Piñata' => 'pinata', 'GRÖẞE Straße' => 'grosse strasse', 'Œuf à la Noël' => 'oeuf a la noel', "Cafe\u{301}" => 'cafe', "I\u{307}ncir" => 'incir'] as $s => $v) ok(fold($s) === $v, "fold $s");

$p = save_product(null, ['name' => 'Kupa', 'barcode' => '869', 'price' => '100', 'cost' => '40', 'low_stock' => '2']);
$r = save_product(null, ['name' => 'Rozet', 'price' => '33.33']);
fails('err_barcode_taken', fn() => save_product(null, ['name' => 'X', 'barcode' => '869']));
fails('err_name', fn() => save_product(null, ['name' => ' ']));
count_stock($p, 1, 10, 1); count_stock($r, 1, 3, 1); ok(stock($p, 1) === 10, 'count');

$t = tok(); $s = make_sale($t, 1, 1, [[$p, 2], [$r, 1], [$p, 1]], 1000, 5000); $x = row('SELECT * FROM sales WHERE id=?', [$s]);
ok($x['subtotal'] === 33333 && $x['total'] === 32333 && $x['card'] === 5000 && $x['cash'] === 27333, 'sale totals');
ok(stock($p, 1) === 7 && stock($r, 1) === 2, 'stock after sale');
ok(make_sale($t, 1, 1, [[$p, 2]], 0, 0) === $s && stock($p, 1) === 7, 'same token sells once');
fails('err_stock', fn() => make_sale(tok(), 1, 1, [[$r, 1], [$p, 8]], 0, 0));
ok(stock($r, 1) === 2 && (int)val('SELECT COUNT(*) FROM sales') === 1, 'failed sale leaves nothing behind');
fails('err_qty', fn() => make_sale(tok(), 1, 1, [[$p, -1]], 0, 0)); fails('err_discount', fn() => make_sale(tok(), 1, 1, [[$p, 1]], 10001, 0));
fails('err_card', fn() => make_sale(tok(), 1, 1, [[$p, 1]], 0, 10001)); fails('err_cart_empty', fn() => make_sale(tok(), 1, 1, [], 0, 0));
$d = date('Y-m-d'); $rep = report($d, $d, null)['sum']; ok($rep['total'] === 32333 && $rep['cost'] === 12000, 'report'); ok(report($d, $d, 2)['sum']['n'] === 0, 'report by branch');
ok(report_ranges('2026-12-30') === ['today' => '2026-12-30', 'this_week' => '2026-12-28', 'this_month' => '2026-12-01'], 'report shortcuts');
ok(report_ranges('2027-01-03')['this_week'] === '2026-12-28' && report_ranges('2027-01-04')['this_week'] === '2027-01-04', 'weeks run from Monday to Sunday');
void_sale($s, 1); ok(stock($p, 1) === 10 && report($d, $d, null)['sum']['total'] === 0, 'void'); fails('err_voided', fn() => void_sale($s, 1));

// Returns: the discount is shared out, and the parts always add up to what was paid.
ok(share(100, 1, 3) === 33 && share(5, 0, 0) === 0 && share(90_000_000_000_000_000, 90_000_000_000_000_000, 90_000_000_000_000_000) === 90_000_000_000_000_000, 'share');
$s = make_sale(tok(), 1, 1, [[$p, 3], [$r, 1]], 1000, 0); [$i, $j] = array_column(sale_lines($s), 'id'); $paid = 32333; $t = tok();
ok(array_sum(array_column(sale_lines($s), 'net')) === $paid, 'line shares add up');
fails('err_return', fn() => return_items(tok(), $s, 1, [$i => '4'], 'cash')); fails('err_return_empty', fn() => return_items(tok(), $s, 1, [$i => '0', $j => '0'], 'cash'));
fails('err_qty', fn() => return_items(tok(), $s, 1, [$i => '-1'], 'cash')); fails('err_form', fn() => return_items(tok(), $s, 1, [999 => '1'], 'cash')); fails('err_form', fn() => return_items(tok(), $s, 1, [$i => '1'], 'gift'));
fails('err_return', fn() => return_items(tok(), $s, 1, [$i => '1', $j => '2'], 'cash')); ok(stock($p, 1) === 7 && !val('SELECT 1 FROM returns'), 'failed return leaves nothing behind');
$x = return_items($t, $s, 1, [$i => '1', $j => ''], 'card'); ok(return_items($t, $s, 1, [$i => '1'], 'card') === $x && stock($p, 1) === 8, 'same token returns once');
$one = (int)val('SELECT total FROM returns WHERE id=?', [$x]); ok($one === 9699, "discounted refund, got $one");
$rep = report($d, $d, null); $z = $rep['sum']; ok($z['total'] === $paid - $one && $z['card'] === -$one && $z['cash'] === $paid && $z['returned'] === $one && $z['cost'] === 8000 && $z['n'] === 1, 'report after a return');
ok($rep['days'][0]['total'] === $z['total'] && $rep['top'][0]['qty'] === 2 && count($rep['returns']) === 1 && report($d, $d, 2)['sum']['returned'] === 0, 'return in days, best sellers and branches');
q("UPDATE sales SET created_at='2020-01-01 10:00:00' WHERE id=?", [$s]);
ok(report('2020-01-01', '2020-01-01', null)['sum']['total'] === $paid && report($d, $d, null)['sum']['total'] === -$one, 'a return counts on its own day');
return_items(tok(), $s, 1, [$i => '2', $j => '1'], 'cash'); ok((int)val('SELECT SUM(total) FROM returns WHERE sale_id=?', [$s]) === $paid && stock($p, 1) === 10 && stock($r, 1) === 3, 'returning everything refunds exactly what was paid');
fails('err_return', fn() => return_items(tok(), $s, 1, [$i => '1'], 'cash'));
$s = make_sale(tok(), 1, 1, [[$p, 3]], 0, 0); return_items(tok(), $s, 1, [sale_lines($s)[0]['id'] => '1'], 'cash'); void_sale($s, 1);
ok(stock($p, 1) === 10 && report($d, $d, null)['sum']['returned'] === $paid, 'voiding after a return restocks only the rest'); fails('err_voided', fn() => return_items(tok(), $s, 1, [1 => '1'], 'cash'));

// VAT is part of the price, follows the discount, and every rounding adds up.
foreach (['20' => 2000, '%20' => 2000, '5,5' => 550, '5.55 %' => 555, '0' => 0, '100' => 10000] as $x => $v) ok(parse_rate((string)$x) === $v, "rate $x");
ok(parse_rate(' ') === null && rate_plain(null) === '' && rate_plain(0) === '0' && rate_plain(550) === '5.5' && rate_plain(1005) === '10.05', 'rate format'); foreach (['101', '100.01', '-1', 'x', '5.555'] as $x) fails('err_vat', fn() => parse_rate($x));
ok(vat_in(12000, 2000) === 2000 && vat_in(100, 2000) === 17 && vat_in(3, 2000) === 1 && vat_in(500, 0) === 0 && vat_in(100, 10000) === 50 && vat_in(90_000_000_000_000_000, 2000) === 15_000_000_000_000_000, 'VAT in a price');
q("UPDATE sales SET created_at='2020-02-01 10:00:00'"); q("UPDATE returns SET created_at='2020-02-01 10:00:00'"); ok(report('2020-02-01', '2020-02-01', null)['vat'] === [], 'no rates, no VAT table');
$v = []; foreach ([['A', '0.99', '20'], ['B', '1.01', '20'], ['C', '10', '1'], ['D', '5', '0'], ['E', '7', '']] as [$x, $y, $z]) { $v[$x] = save_product(null, ['name' => "vat $x", 'price' => $y, 'vat_rate' => $z]); count_stock($v[$x], 1, 50, 1); }
$vat = fn($from) => array_column(report($from, $from, null)['vat'], null, 'rate');
$s = make_sale(tok(), 1, 1, [[$v['A'], 3], [$v['B'], 7], [$v['C'], 1], [$v['D'], 1], [$v['E'], 1]], 333, 0); $l = sale_lines($s); $z = $vat($d);
ok(array_sum(array_column($l, 'paid')) === 2871 && array_column($l, 'paid') === array_column($l, 'net'), 'paid parts add up');
ok(array_keys($z) === [2000, 100, 0] && $z[2000]['vat'] === vat_in($l[0]['paid'] + $l[1]['paid'], 2000) && $z[2000]['gross'] === $l[0]['paid'] + $l[1]['paid'] && $z[100]['vat'] === vat_in($l[2]['paid'], 100) && $z[0]['vat'] === 0, 'VAT by rate');
ok(2871 - array_sum(array_column($z, 'gross')) === $l[4]['paid'] && $vat('2020-02-01') === [], 'goods without a rate stay out');
save_product($v['A'], ['name' => 'vat A', 'price' => '9', 'vat_rate' => '10']); ok($vat($d) === $z, 'a new rate leaves old sales alone');
q("UPDATE sales SET created_at='2020-03-01 10:00:00' WHERE id=?", [$s]);
for ($i = 0; $i < 7; $i++) return_items(tok(), $s, 1, [$l[1]['id'] => '1'] + ($i < 3 ? [$l[0]['id'] => '1'] : []) + ($i ? [] : [$l[2]['id'] => '1', $l[3]['id'] => '1', $l[4]['id'] => '1']), 'cash');
ok($vat('2020-03-01') === $z, 'a return leaves the VAT of the sale day alone'); foreach ($vat($d) as $x => $y) ok($y['gross'] === -$z[$x]['gross'] && $y['vat'] === -$z[$x]['vat'], "returning everything takes back all VAT at $x");
void_sale($s, 1); ok($vat($d) === [] && $vat('2020-03-01') === [], 'voided sales have no VAT');

$t = request_transfer($p, 1, 2, 4, 1); ok(stock($p, 1) === 10, 'request moves nothing'); decide_transfer($t, true, 1); ok(stock($p, 1) === 6 && stock($p, 2) === 4, 'transfer'); fails('err_decided', fn() => decide_transfer($t, true, 1));
$t = request_transfer($p, 1, 2, 99, 1); fails('err_stock', fn() => decide_transfer($t, true, 1)); ok(val('SELECT status FROM transfers WHERE id=?', [$t]) === 'pending', 'failed approval stays pending'); fails('err_same_branch', fn() => request_transfer($p, 1, 1, 1, 1));
ok(!rows('SELECT 1 FROM stock s WHERE qty<>(SELECT COALESCE(SUM(delta),0) FROM movements m WHERE m.product_id=s.product_id AND m.branch_id=s.branch_id)'), 'history adds up to stock');

save_product($p, ['name' => 'Kupa', 'barcode' => '869', 'price' => '100', 'cost' => '40', 'low_stock' => '2', 'vat_rate' => '5,5']);
$f = tempnam(sys_get_temp_dir(), 'r'); lang('tr');
file_put_contents($f, "Ad;Barkod;Fiyat;Stok\nKupa Büyük;869;120,50;9\n\"Defter; çizgili\";111;25;5\n"); ok(import_products($f, 1, 1) === [1, 1], 'import counts');
$k = row("SELECT * FROM products WHERE barcode='869'"); ok($k['price'] === 12050 && $k['cost'] === 4000 && $k['low_stock'] === 2 && $k['vat_rate'] === 550 && stock($p, 1) === 9, 'import keeps missing columns');
file_put_contents($f, "Ad;Fiyat\nYeni;10\nBozuk;abc\n"); fails('err_csv_line', fn() => import_products($f, 1, 1)); ok(!val("SELECT 1 FROM products WHERE name='Yeni'"), 'bad import saves nothing');
file_put_contents($f, mb_convert_encoding("Ürün;Fiyat\nŞişe;10\n", 'ISO-8859-9', 'UTF-8')); import_products($f, 1, 1); ok((bool)val("SELECT 1 FROM products WHERE name='Şişe'"), 'old Excel encoding');
ok(csv_safe('=1+1') === "'=1+1" && csv_safe('-5') === '-5', 'csv formulas');
$a = require ROOT . '/lang/en.php';
preg_match_all("/\b(?:te?|UserError|flash)\('([a-z_]*[a-z])'/", implode('', array_map('file_get_contents', [...glob(ROOT . '/views/*.php'), ...glob(ROOT . '/src/*.php'), ROOT . '/public/index.php'])), $m);
foreach (array_unique($m[1]) as $key) ok(isset($a[$key]), "missing text: $key");
foreach (array_keys(LANGS) as $l) {
    $b = require ROOT . "/lang/$l.php"; ok(!array_diff_key($a, $b) && !array_diff_key($b, $a), "$l has every text");
    foreach ($a as $key => $s) { preg_match_all('/\{\w+\}/', $s, $x); preg_match_all('/\{\w+\}/', $b[$key] ?? '', $y); sort($x[0]); sort($y[0]); ok($x[0] === $y[0], "$l placeholders differ: $key"); }
    // The headings named in the import help, and the ones the export writes, must both be understood.
    lang($l); preg_match('/: ([^.]+)\./u', $b['import_hint'], $m); $help = array_map('trim', explode(';', $m[1])); $out = array_map(fn($k) => $b[$k], ['name', 'barcode', 'category', 'price', 'cost', 'stock', 'low_stock', 'vat_rate']);
    foreach ([$help, $out] as $i => $heads) {
        file_put_contents($f, implode(';', $heads) . "\n$l$i;$l$i;C;1234" . NUMBERS[$l][1] . "50;2;7;3;5" . NUMBERS[$l][1] . "5\n"); import_products($f, 1, 1);
        $k = row('SELECT * FROM products WHERE barcode=?', ["$l$i"]); ok($k && [$k['name'], $k['category'], $k['price'], $k['cost'], $k['low_stock'], $k['vat_rate'], stock($k['id'], 1)] === ["$l$i", 'C', 123450, 200, 3, 550, 7], "$l import headings $i");
    }
}
unlink($f);

// Twelve tills fight over the last five items.
$f = tempnam(sys_get_temp_dir(), 'r'); db($f); q("INSERT INTO branches(name) VALUES('A')"); q("INSERT INTO users(username,password,role) VALUES('u','x','admin')"); count_stock(save_product(null, ['name' => 'Son', 'price' => '1']), 1, 5, 1);
$h = []; for ($i = 0; $i < 12; $i++) $h[] = popen(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' sell ' . escapeshellarg($f), 'r');
$out = ''; foreach ($h as $x) { $out .= stream_get_contents($x); pclose($x); } ok(substr_count($out, 'S') === 5 && substr_count($out, 'N') === 7 && stock(1, 1) === 0, "race: $out"); remove_test_db($f);

// A backup includes current committed WAL data and is independent of later changes.
$f = tempnam(sys_get_temp_dir(), 'r'); db($f);
q("INSERT INTO branches(name) VALUES('Main')"); q("INSERT INTO users(username,password,role) VALUES('admin','x','admin')");
$p = save_product(null, ['name' => 'Snapshot test', 'price' => '12']);
count_stock($p, 1, 8, 1); make_sale(tok(), 1, 1, [[$p, 2]], 0, 0);
$folders = fn() => glob(sys_get_temp_dir() . '/rafta-*', GLOB_ONLYDIR); $was = $folders();
$copy = backup_database();
ok($folders() === $was, 'backup leaves no temporary folder'); if (PHP_OS_FAMILY !== 'Windows') ok((fileperms($copy) & 0777) === 0600, 'backup is private');
count_stock($p, 1, 3, 1);
$b = new PDO('sqlite:' . $copy);
ok($b->query('PRAGMA integrity_check')->fetchColumn() === 'ok', 'backup integrity');
ok((int)$b->query('SELECT qty FROM stock')->fetchColumn() === 6, 'backup includes current committed stock');
ok((int)$b->query('SELECT total FROM sales')->fetchColumn() === 2400, 'backup includes sale');
ok(stock($p, 1) === 3, 'backup does not change active database');
$b = null; unlink($copy); remove_test_db($f);

// A shop from an older version gets its search names rebuilt when the database is opened.
$f = tempnam(sys_get_temp_dir(), 'r'); db($f); $p = save_product(null, ['name' => 'Café', 'price' => '1']);
q("UPDATE products SET name_search='café'"); q("DELETE FROM settings WHERE k='search_version'"); db($f);
ok(val('SELECT name_search FROM products WHERE id=?', [$p]) === 'cafe' && setting('search_version') === SEARCH_VERSION, 'old search names are rebuilt'); remove_test_db($f);

// A shop from before VAT gets the new columns, and its records stay as they were.
$f = tempnam(sys_get_temp_dir(), 'r'); db($f); q("INSERT INTO branches(name) VALUES('A')"); q("INSERT INTO users(username,password,role) VALUES('u','x','admin')"); $p = save_product(null, ['name' => 'Eski', 'price' => '12']); count_stock($p, 1, 9, 1);
$s = make_sale(tok(), 1, 1, [[$p, 2]], 0, 0); return_items(tok(), $s, 1, [1 => '1'], 'cash'); foreach (NEW_COLUMNS as [$t, $c]) db()->exec("ALTER TABLE $t DROP COLUMN $c"); $was = [row('SELECT * FROM products'), row('SELECT * FROM sale_items'), row('SELECT * FROM return_items')];
db($f); foreach (NEW_COLUMNS as [$t, $c]) ok(has_column($t, $c), "$t.$c is added"); foreach (['products', 'sale_items', 'return_items'] as $i => $t) ok(array_intersect_key(row("SELECT * FROM $t"), $was[$i]) === $was[$i], "$t rows are kept");
$d = date('Y-m-d'); return_items(tok(), $s, 1, [1 => '1'], 'cash'); ok(report($d, $d, null)['vat'] === [] && report($d, $d, null)['sum']['total'] === 0, 'old sales have no VAT and can still be returned');
save_product($p, ['name' => 'Eski', 'price' => '12', 'vat_rate' => '20']); make_sale(tok(), 1, 1, [[$p, 1]], 0, 0); ok(report($d, $d, null)['vat'] === [['rate' => 2000, 'gross' => 1200, 'vat' => 200]], 'VAT after the upgrade'); remove_test_db($f);
echo $bad ? "$bad of $n checks failed\n" : "All $n checks passed\n"; exit($bad ? 1 : 0);
